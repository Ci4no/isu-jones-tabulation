<?php
session_start();

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');
header('Access-Control-Allow-Headers: Content-Type');

// Set Manila timezone FIRST — fixes all strtotime() and date() calls
date_default_timezone_set('Asia/Manila');

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    http_response_code(401);
    exit(json_encode(['error' => 'Unauthorized access', 'code' => 401]));
}

$inputs = [
    'office' => filter_input(INPUT_GET, 'office', FILTER_VALIDATE_INT) ?: null,
    'from'   => filter_input(INPUT_GET, 'from', FILTER_VALIDATE_REGEXP, [
        'options' => ['regexp' => '/^\d{4}-\d{2}-\d{2}$/']
    ]) ?: null,
    'to'     => filter_input(INPUT_GET, 'to', FILTER_VALIDATE_REGEXP, [
        'options' => ['regexp' => '/^\d{4}-\d{2}-\d{2}$/']
    ]) ?: null
];

try {
    require_once __DIR__ . "/../includes/config.php";
    if (!$conn || $conn->connect_error) {
        throw new Exception("DB Connection failed");
    }
} catch (Exception $e) {
    http_response_code(500);
    exit(json_encode(['error' => 'Database unavailable', 'code' => 500]));
}

function executeQuery($conn, $sql, $types, $params) {
    $stmt = $conn->prepare($sql);
    if (!$stmt) throw new Exception("Prepare failed: " . $conn->error);
    if (!empty($params)) $stmt->bind_param($types, ...$params);
    if (!$stmt->execute()) throw new Exception("Execute failed: " . $stmt->error);
    return $stmt->get_result();
}

$where_conditions = [];
$queryParams = [];
$types = '';

if ($inputs['office']) {
    $where_conditions[] = 'r.office_id = ?';
    $queryParams[] = $inputs['office'];
    $types .= 'i';
}

if ($inputs['from'] && $inputs['to']) {
    $where_conditions[] = 'DATE(r.created_at) BETWEEN ? AND ?';
    $queryParams[] = $inputs['from'];
    $queryParams[] = $inputs['to'];
    $types .= 'ss';
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

$rating_formula = "(COALESCE(r.sq0,0) + COALESCE(r.sq1,0) + COALESCE(r.sq2,0) + COALESCE(r.sq3,0) + COALESCE(r.sq4,0) + 
                   COALESCE(r.sq5,0) + COALESCE(r.sq6,0) + COALESCE(r.sq7,0) + COALESCE(r.sq8,0) + COALESCE(r.sq9,0)) / 10.0";

// Total count
$total_result = executeQuery($conn, "SELECT COUNT(*) as total FROM survey_responses r $where_clause", $types, $queryParams);
$total = $total_result->fetch_assoc()['total'];

// Office ratings
$officeLabels = [];
$officeRatings = [];
$office_result = executeQuery($conn,
    "SELECT o.office_name, ROUND(AVG($rating_formula), 2) as avg_rating, COUNT(*) as response_count
     FROM survey_responses r 
     JOIN offices o ON r.office_id = o.id 
     $where_clause 
     GROUP BY o.id, o.office_name 
     HAVING response_count > 0
     ORDER BY avg_rating DESC",
    $types, $queryParams);
while ($row = $office_result->fetch_assoc()) {
    $officeLabels[]  = $row['office_name'];
    $officeRatings[] = (float)$row['avg_rating'];
}

// Daily trend
$days   = [];
$counts = [];
$trend_result = executeQuery($conn,
    "SELECT DATE(r.created_at) as day, COUNT(*) as count 
     FROM survey_responses r 
     $where_clause 
     GROUP BY DATE(r.created_at) 
     ORDER BY day DESC LIMIT 30",
    $types, $queryParams);
while ($row = $trend_result->fetch_assoc()) {
    $days[]   = date('M d', strtotime($row['day']));
    $counts[] = (int)$row['count'];
}
$days   = array_reverse($days);
$counts = array_reverse($counts);

// Sentiment distribution
$ratingLabels = ["5⭐", "4⭐", "3⭐", "2⭐", "1⭐"];
$ratingCounts = array_fill(0, 5, 0);
$pie_result = executeQuery($conn,
    "SELECT ROUND($rating_formula, 0) as rating, COUNT(*) as count 
     FROM survey_responses r $where_clause 
     GROUP BY rating",
    $types, $queryParams);
while ($row = $pie_result->fetch_assoc()) {
    $rating = max(1, min(5, (int)$row['rating']));
    $ratingCounts[5 - $rating] = (int)$row['count'];
}

// Recent responses for table
$responses = [];
$table_result = executeQuery($conn,
    "SELECT r.*, o.office_name, ROUND($rating_formula, 1) as computed_rating
     FROM survey_responses r 
     JOIN offices o ON r.office_id = o.id 
     $where_clause 
     ORDER BY r.created_at DESC LIMIT 50",
    $types, $queryParams);
while ($row = $table_result->fetch_assoc()) {
    // No manual +15 hours offset — timezone is already Asia/Manila
    $row['created_at'] = date('M d, Y h:i A', strtotime($row['created_at']));
    $row['rating']     = $row['computed_rating'];
    $row['comments']   = !empty($row['comments']) ? $row['comments'] : 'No comments';
    $responses[] = $row;
}

$overall_avg = !empty($officeRatings) ? array_sum($officeRatings) / count($officeRatings) : 0;

$conn->close();

echo json_encode([
    'success'        => true,
    'timestamp'      => date('Y-m-d H:i:s'),
    'total'          => (int)$total,
    'overall_avg'    => round($overall_avg, 2),
    'officeLabels'   => $officeLabels,
    'officeRatings'  => $officeRatings,
    'days'           => $days,
    'counts'         => $counts,
    'ratingLabels'   => $ratingLabels,
    'ratingCounts'   => $ratingCounts,
    'responses'      => $responses,
    'filters_applied'=> array_filter($inputs)
], JSON_NUMERIC_CHECK);
?>