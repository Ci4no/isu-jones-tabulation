-- phpMyAdmin SQL Dump
-- version 5.2.2
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Generation Time: Apr 21, 2026 at 07:48 PM
-- Server version: 11.4.10-MariaDB
-- PHP Version: 8.4.18

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `isujone2_intrams_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `events`
--

CREATE TABLE `events` (
  `event_id` int(11) NOT NULL,
  `event_name` varchar(150) NOT NULL,
  `category` enum('Sports','Socio-Cultural','Pageant') NOT NULL DEFAULT 'Sports',
  `event_type` enum('team','individual','pageant') NOT NULL DEFAULT 'team',
  `event_date` date DEFAULT NULL,
  `event_time` time DEFAULT NULL,
  `max_points` int(11) DEFAULT 100,
  `venue` varchar(100) DEFAULT NULL,
  `status` enum('Upcoming','Ongoing','Done') DEFAULT 'Upcoming',
  `image_path` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `max_participants_per_dept` tinyint(4) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `reveal_locked` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `events`
--

INSERT INTO `events` (`event_id`, `event_name`, `category`, `event_type`, `event_date`, `event_time`, `max_points`, `venue`, `status`, `image_path`, `description`, `max_participants_per_dept`, `created_at`, `reveal_locked`) VALUES
(17, 'Bleacher Cheer', 'Socio-Cultural', 'team', '2026-04-21', '13:00:00', 100, 'Sports Complex', 'Upcoming', 'event_1774850790_275.jpeg', NULL, 1, '2026-03-25 08:49:33', 1),
(19, 'Charcoal Rendering', 'Socio-Cultural', 'team', '2026-04-20', '08:00:00', 100, 'TBA', 'Ongoing', 'event_1774850765_424.jpeg', NULL, 1, '2026-03-25 09:00:07', 1),
(26, 'Festival Dance', 'Socio-Cultural', 'team', '2026-04-21', '13:00:00', 100, 'Sports Complex', 'Upcoming', 'event_1774850745_621.jpeg', NULL, 1, '2026-03-30 05:11:11', 1),
(27, 'Music Video-Making Competition', 'Socio-Cultural', 'team', '2026-04-20', '08:00:00', 100, '', 'Ongoing', 'event_1774849850_407.jpeg', NULL, 1, '2026-03-30 05:11:49', 1),
(28, 'Remake IT Action', 'Socio-Cultural', 'team', '2026-04-20', '08:00:00', 100, '', 'Upcoming', 'event_1774850295_170.jpeg', NULL, 1, '2026-03-30 05:12:33', 1),
(29, 'Progmote', 'Socio-Cultural', 'team', NULL, NULL, 100, '', 'Ongoing', 'event_1774850347_462.jpeg', NULL, 1, '2026-03-30 05:12:56', 1),
(30, 'Found-Object Mosaic', 'Socio-Cultural', 'team', NULL, NULL, 100, '', 'Ongoing', 'event_1774850380_252.jpeg', NULL, 1, '2026-03-30 05:13:21', 1),
(31, 'Digital Poster Making', 'Socio-Cultural', 'team', NULL, NULL, 100, '', 'Ongoing', 'event_1774850402_684.jpeg', NULL, 1, '2026-03-30 05:13:49', 1),
(32, 'Photo Essay', 'Socio-Cultural', 'team', NULL, NULL, 100, '', 'Ongoing', 'event_1774850437_792.jpeg', NULL, 1, '2026-03-30 05:14:08', 1),
(33, 'Color Pencil Rendering', 'Socio-Cultural', 'team', NULL, NULL, 100, '', 'Ongoing', 'event_1774850466_614.jpeg', NULL, 1, '2026-03-30 05:14:24', 1),
(34, 'Pencil Drawing', 'Socio-Cultural', 'team', NULL, NULL, 100, '', 'Ongoing', 'event_1774850485_169.jpeg', NULL, 1, '2026-03-30 05:14:44', 1),
(37, 'Trashion Show', 'Socio-Cultural', 'team', NULL, NULL, 100, '', 'Done', 'event_1774850529_205.jpeg', NULL, 1, '2026-03-30 05:15:52', 0),
(38, 'Booth Competiton', 'Socio-Cultural', 'team', NULL, NULL, 100, '', 'Ongoing', 'event_1774850549_762.jpeg', NULL, 1, '2026-03-30 05:16:30', 1),
(40, 'Duet Original Song Composition', 'Socio-Cultural', 'team', '2026-04-20', '18:00:00', 100, '', 'Done', 'event_1774850704_333.jpeg', NULL, 1, '2026-03-30 05:17:14', 0),
(41, 'Solo Original Song Composition', 'Socio-Cultural', 'team', '2026-04-20', '18:00:00', 100, '', 'Done', 'event_1774877763_846.jpeg', NULL, 1, '2026-03-30 05:17:58', 0),
(42, 'Bible Quiz Bee', 'Socio-Cultural', 'team', NULL, NULL, 100, '', 'Upcoming', 'event_1774850806_324.jpeg', NULL, 1, '2026-03-30 05:18:13', 1),
(43, 'Battle of the Bands', 'Socio-Cultural', 'team', '2026-04-20', '18:00:00', 100, '', 'Done', 'event_1774878336_596.jpeg', NULL, 1, '2026-03-30 13:45:36', 0),
(52, 'Mr. & Ms. ISU-J', 'Pageant', 'pageant', '2026-04-21', '18:00:00', 100, 'Sports Complex', 'Done', 'event_1776673366_724.jpeg', NULL, 1, '2026-04-18 14:48:45', 1),
(53, 'Mobile Legends: Men', 'Socio-Cultural', 'team', '2026-04-20', '09:00:00', 100, 'Agri Building', 'Ongoing', 'event_1776524035_478.jpg', NULL, 2, '2026-04-18 14:53:55', 1),
(54, 'Mobile Legends: Women', 'Socio-Cultural', 'team', '2026-04-20', '09:00:00', 100, 'Agri Building', 'Upcoming', 'event_1776524080_718.jpg', NULL, 1, '2026-04-18 14:54:40', 1);

-- --------------------------------------------------------

--
-- Table structure for table `event_points`
--

CREATE TABLE `event_points` (
  `id` int(11) NOT NULL,
  `event_id` int(11) NOT NULL,
  `rank_place` tinyint(4) NOT NULL,
  `points` int(11) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `event_points`
--

INSERT INTO `event_points` (`id`, `event_id`, `rank_place`, `points`) VALUES
(271, 29, 1, 4),
(272, 29, 2, 3),
(273, 29, 3, 2),
(274, 29, 4, 1),
(275, 29, 5, 0),
(276, 30, 1, 4),
(277, 30, 2, 3),
(278, 30, 3, 2),
(279, 30, 4, 1),
(280, 30, 5, 0),
(281, 31, 1, 4),
(282, 31, 2, 3),
(283, 31, 3, 2),
(284, 31, 4, 1),
(285, 31, 5, 0),
(286, 32, 1, 4),
(287, 32, 2, 3),
(288, 32, 3, 2),
(289, 32, 4, 1),
(290, 32, 5, 0),
(291, 33, 1, 4),
(292, 33, 2, 3),
(293, 33, 3, 2),
(294, 33, 4, 1),
(295, 33, 5, 0),
(296, 34, 1, 4),
(297, 34, 2, 3),
(298, 34, 3, 2),
(299, 34, 4, 1),
(300, 34, 5, 0),
(306, 37, 1, 4),
(307, 37, 2, 3),
(308, 37, 3, 2),
(309, 37, 4, 1),
(310, 37, 5, 0),
(311, 38, 1, 4),
(312, 38, 2, 3),
(313, 38, 3, 2),
(314, 38, 4, 1),
(315, 38, 5, 0),
(351, 42, 1, 4),
(352, 42, 2, 3),
(353, 42, 3, 2),
(354, 42, 4, 1),
(355, 42, 5, 0),
(446, 53, 1, 4),
(447, 53, 2, 3),
(448, 53, 3, 2),
(449, 53, 4, 1),
(450, 53, 5, 0),
(456, 43, 1, 4),
(457, 43, 2, 3),
(458, 43, 3, 2),
(459, 43, 4, 1),
(460, 43, 5, 0),
(461, 41, 1, 4),
(462, 41, 2, 3),
(463, 41, 3, 2),
(464, 41, 4, 1),
(465, 41, 5, 0),
(466, 40, 1, 4),
(467, 40, 2, 3),
(468, 40, 3, 2),
(469, 40, 4, 1),
(470, 40, 5, 0),
(471, 17, 1, 4),
(472, 17, 2, 3),
(473, 17, 3, 2),
(474, 17, 4, 1),
(475, 17, 5, 0),
(476, 26, 1, 4),
(477, 26, 2, 3),
(478, 26, 3, 2),
(479, 26, 4, 1),
(480, 26, 5, 0),
(481, 19, 1, 4),
(482, 19, 2, 3),
(483, 19, 3, 2),
(484, 19, 4, 1),
(485, 19, 5, 0),
(486, 27, 1, 4),
(487, 27, 2, 3),
(488, 27, 3, 2),
(489, 27, 4, 1),
(490, 27, 5, 0),
(491, 28, 1, 4),
(492, 28, 2, 3),
(493, 28, 3, 2),
(494, 28, 4, 1),
(495, 28, 5, 0),
(496, 54, 1, 4),
(497, 54, 2, 3),
(498, 54, 3, 2),
(499, 54, 4, 1),
(500, 54, 5, 0),
(501, 52, 1, 4),
(502, 52, 2, 3),
(503, 52, 3, 2),
(504, 52, 4, 1),
(505, 52, 5, 0);

-- --------------------------------------------------------

--
-- Table structure for table `event_registrations`
--

CREATE TABLE `event_registrations` (
  `reg_id` int(11) NOT NULL,
  `event_id` int(11) NOT NULL,
  `team_id` int(11) DEFAULT NULL,
  `student_id` int(11) DEFAULT NULL,
  `dept_slot` tinyint(4) DEFAULT 1,
  `participant_type` enum('team','student') NOT NULL DEFAULT 'team'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `event_registrations`
--

INSERT INTO `event_registrations` (`reg_id`, `event_id`, `team_id`, `student_id`, `dept_slot`, `participant_type`) VALUES
(5, 17, 5, NULL, 1, 'team'),
(6, 17, 6, NULL, 1, 'team'),
(7, 17, 7, NULL, 1, 'team'),
(8, 17, 8, NULL, 1, 'team'),
(13, 19, 5, NULL, 1, 'team'),
(14, 19, 6, NULL, 1, 'team'),
(15, 19, 7, NULL, 1, 'team'),
(16, 19, 8, NULL, 1, 'team'),
(92, 26, 5, NULL, 1, 'team'),
(93, 26, 6, NULL, 1, 'team'),
(94, 26, 7, NULL, 1, 'team'),
(95, 26, 8, NULL, 1, 'team'),
(96, 27, 5, NULL, 1, 'team'),
(97, 27, 6, NULL, 1, 'team'),
(98, 27, 7, NULL, 1, 'team'),
(99, 27, 8, NULL, 1, 'team'),
(100, 28, 5, NULL, 1, 'team'),
(101, 28, 6, NULL, 1, 'team'),
(102, 28, 7, NULL, 1, 'team'),
(103, 28, 8, NULL, 1, 'team'),
(108, 30, 5, NULL, 1, 'team'),
(109, 30, 6, NULL, 1, 'team'),
(110, 30, 7, NULL, 1, 'team'),
(111, 30, 8, NULL, 1, 'team'),
(112, 31, 5, NULL, 1, 'team'),
(113, 31, 6, NULL, 1, 'team'),
(114, 31, 7, NULL, 1, 'team'),
(115, 31, 8, NULL, 1, 'team'),
(116, 32, 5, NULL, 1, 'team'),
(117, 32, 6, NULL, 1, 'team'),
(118, 32, 7, NULL, 1, 'team'),
(119, 32, 8, NULL, 1, 'team'),
(120, 33, 5, NULL, 1, 'team'),
(121, 33, 6, NULL, 1, 'team'),
(122, 33, 7, NULL, 1, 'team'),
(123, 33, 8, NULL, 1, 'team'),
(124, 34, 5, NULL, 1, 'team'),
(125, 34, 6, NULL, 1, 'team'),
(126, 34, 7, NULL, 1, 'team'),
(127, 34, 8, NULL, 1, 'team'),
(136, 37, 5, NULL, 1, 'team'),
(137, 37, 6, NULL, 1, 'team'),
(138, 37, 7, NULL, 1, 'team'),
(139, 37, 8, NULL, 1, 'team'),
(140, 38, 5, NULL, 1, 'team'),
(141, 38, 6, NULL, 1, 'team'),
(142, 38, 7, NULL, 1, 'team'),
(143, 38, 8, NULL, 1, 'team'),
(148, 40, 5, NULL, 1, 'team'),
(149, 40, 6, NULL, 1, 'team'),
(150, 40, 7, NULL, 1, 'team'),
(151, 40, 8, NULL, 1, 'team'),
(152, 41, 5, NULL, 1, 'team'),
(153, 41, 6, NULL, 1, 'team'),
(154, 41, 7, NULL, 1, 'team'),
(155, 41, 8, NULL, 1, 'team'),
(156, 42, 5, NULL, 1, 'team'),
(157, 42, 6, NULL, 1, 'team'),
(158, 42, 7, NULL, 1, 'team'),
(159, 42, 8, NULL, 1, 'team'),
(174, 43, 5, NULL, 1, 'team'),
(175, 43, 6, NULL, 1, 'team'),
(176, 43, 7, NULL, 1, 'team'),
(177, 43, 8, NULL, 1, 'team'),
(310, 52, 8, 26, 1, 'student'),
(311, 52, 8, 27, 2, 'student'),
(312, 52, 8, 28, 3, 'student'),
(313, 52, 8, 25, 4, 'student'),
(314, 52, 7, 20, 1, 'student'),
(315, 52, 7, 17, 2, 'student'),
(316, 52, 7, 18, 3, 'student'),
(317, 52, 7, 19, 4, 'student'),
(318, 52, 6, 24, 1, 'student'),
(319, 52, 6, 21, 2, 'student'),
(320, 52, 6, 23, 3, 'student'),
(321, 52, 6, 22, 4, 'student'),
(322, 53, 5, NULL, 1, 'team'),
(323, 53, 5, NULL, 2, 'team'),
(324, 53, 6, NULL, 1, 'team'),
(325, 53, 6, NULL, 2, 'team'),
(326, 53, 7, NULL, 1, 'team'),
(327, 53, 7, NULL, 2, 'team'),
(328, 53, 8, NULL, 1, 'team'),
(329, 53, 8, NULL, 2, 'team'),
(338, 29, 5, NULL, 1, 'team'),
(339, 29, 6, NULL, 1, 'team'),
(340, 29, 7, NULL, 1, 'team'),
(341, 29, 8, NULL, 1, 'team'),
(342, 54, 5, NULL, 1, 'team'),
(343, 54, 6, NULL, 1, 'team'),
(344, 54, 7, NULL, 1, 'team'),
(345, 54, 8, NULL, 1, 'team');

-- --------------------------------------------------------

--
-- Table structure for table `judge_events`
--

CREATE TABLE `judge_events` (
  `id` int(11) NOT NULL,
  `judge_id` int(11) NOT NULL,
  `event_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `judge_events`
--

INSERT INTO `judge_events` (`id`, `judge_id`, `event_id`) VALUES
(78, 13, 52),
(69, 14, 17),
(71, 14, 19),
(70, 14, 26),
(72, 14, 27),
(73, 14, 28),
(43, 14, 29),
(44, 14, 30),
(45, 14, 31),
(46, 14, 32),
(47, 14, 33),
(48, 14, 34),
(49, 14, 37),
(50, 14, 38),
(68, 14, 40),
(67, 14, 41),
(53, 14, 42),
(66, 14, 43),
(61, 14, 53),
(74, 14, 54),
(79, 15, 52),
(76, 16, 52);

-- --------------------------------------------------------

--
-- Table structure for table `leaderboard_cache`
--

CREATE TABLE `leaderboard_cache` (
  `team_id` int(11) NOT NULL,
  `sports_points` int(11) DEFAULT 0,
  `sports_gold` int(11) DEFAULT 0,
  `sports_silver` int(11) DEFAULT 0,
  `sports_bronze` int(11) DEFAULT 0,
  `sports_rank` int(11) DEFAULT 0,
  `socio_points` int(11) DEFAULT 0,
  `socio_gold` int(11) DEFAULT 0,
  `socio_silver` int(11) DEFAULT 0,
  `socio_bronze` int(11) DEFAULT 0,
  `socio_rank` int(11) DEFAULT 0,
  `total_points` int(11) DEFAULT 0,
  `gold_medals` int(11) DEFAULT 0,
  `silver_medals` int(11) DEFAULT 0,
  `bronze_medals` int(11) DEFAULT 0,
  `current_rank` int(11) DEFAULT 0,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `pageant_criteria`
--

CREATE TABLE `pageant_criteria` (
  `criteria_id` int(11) NOT NULL,
  `event_id` int(11) NOT NULL,
  `phase_type` enum('prelim','final') NOT NULL DEFAULT 'prelim',
  `criteria_name` varchar(120) NOT NULL,
  `weight_pct` decimal(5,2) DEFAULT 100.00,
  `max_score` decimal(8,2) DEFAULT 100.00,
  `sort_order` tinyint(4) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `pageant_criteria`
--

INSERT INTO `pageant_criteria` (`criteria_id`, `event_id`, `phase_type`, `criteria_name`, `weight_pct`, `max_score`, `sort_order`) VALUES
(144, 52, 'final', 'Final Q&A', 40.00, 40.00, 0),
(145, 52, 'final', 'Beauty', 60.00, 60.00, 1),
(146, 52, 'prelim', 'Production Number', 10.00, 10.00, 0),
(147, 52, 'prelim', 'Swimwear Competitons', 20.00, 20.00, 1),
(148, 52, 'prelim', 'Modern Filipiña/Barong Attire', 20.00, 20.00, 2),
(149, 52, 'prelim', 'Beauty', 25.00, 25.00, 3),
(150, 52, 'prelim', 'Q&A', 25.00, 25.00, 4);

-- --------------------------------------------------------

--
-- Table structure for table `pageant_scores`
--

CREATE TABLE `pageant_scores` (
  `ps_id` int(11) NOT NULL,
  `event_id` int(11) NOT NULL,
  `phase_type` enum('prelim','final') NOT NULL DEFAULT 'prelim',
  `criteria_id` int(11) NOT NULL,
  `team_id` int(11) DEFAULT NULL,
  `student_id` int(11) DEFAULT NULL,
  `judge_id` int(11) NOT NULL,
  `raw_score` decimal(8,2) DEFAULT 0.00,
  `recorded_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `pageant_scores`
--

INSERT INTO `pageant_scores` (`ps_id`, `event_id`, `phase_type`, `criteria_id`, `team_id`, `student_id`, `judge_id`, `raw_score`, `recorded_at`) VALUES
(518, 52, 'prelim', 146, NULL, 17, 16, 7.70, '2026-04-21 12:50:10'),
(519, 52, 'prelim', 146, NULL, 20, 16, 8.10, '2026-04-21 12:36:19'),
(520, 52, 'prelim', 146, NULL, 26, 16, 6.70, '2026-04-21 12:51:42'),
(521, 52, 'prelim', 146, NULL, 28, 16, 5.90, '2026-04-21 12:54:45'),
(522, 52, 'prelim', 146, NULL, 22, 16, 5.20, '2026-04-21 12:54:34'),
(523, 52, 'prelim', 146, NULL, 21, 16, 5.80, '2026-04-21 12:56:17'),
(524, 52, 'prelim', 146, NULL, 24, 16, 5.50, '2026-04-21 12:45:58'),
(525, 52, 'prelim', 146, NULL, 17, 13, 10.00, '2026-04-21 12:50:12'),
(526, 52, 'prelim', 146, NULL, 18, 16, 6.80, '2026-04-21 12:59:29'),
(527, 52, 'prelim', 146, NULL, 26, 13, 10.00, '2026-04-21 12:52:05'),
(528, 52, 'prelim', 146, NULL, 24, 13, 10.00, '2026-04-21 12:45:38'),
(529, 52, 'prelim', 146, NULL, 20, 13, 9.00, '2026-04-21 12:36:56'),
(530, 52, 'prelim', 146, NULL, 27, 16, 6.90, '2026-04-21 12:39:10'),
(531, 52, 'prelim', 146, NULL, 27, 13, 8.00, '2026-04-21 12:39:20'),
(532, 52, 'prelim', 146, NULL, 17, 15, 9.00, '2026-04-21 12:59:06'),
(533, 52, 'prelim', 146, NULL, 26, 15, 8.00, '2026-04-21 12:58:58'),
(534, 52, 'prelim', 146, NULL, 25, 16, 5.50, '2026-04-21 12:41:27'),
(535, 52, 'prelim', 146, NULL, 28, 15, 7.00, '2026-04-21 12:58:47'),
(536, 52, 'prelim', 146, NULL, 23, 16, 5.20, '2026-04-21 12:43:46'),
(537, 52, 'prelim', 146, NULL, 28, 13, 8.00, '2026-04-21 12:53:09'),
(538, 52, 'prelim', 146, NULL, 25, 13, 8.00, '2026-04-21 12:41:49'),
(539, 52, 'prelim', 146, NULL, 22, 15, 7.00, '2026-04-21 12:57:43'),
(540, 52, 'prelim', 146, NULL, 21, 15, 6.00, '2026-04-21 12:58:28'),
(541, 52, 'prelim', 146, NULL, 18, 15, 8.00, '2026-04-21 12:58:06'),
(542, 52, 'prelim', 146, NULL, 22, 13, 9.00, '2026-04-21 12:54:51'),
(543, 52, 'prelim', 146, NULL, 20, 15, 9.00, '2026-04-21 13:00:00'),
(544, 52, 'prelim', 146, NULL, 27, 15, 8.00, '2026-04-21 13:00:13'),
(545, 52, 'prelim', 146, NULL, 23, 13, 10.00, '2026-04-21 12:44:02'),
(546, 52, 'prelim', 146, NULL, 25, 15, 8.00, '2026-04-21 13:00:28'),
(547, 52, 'prelim', 146, NULL, 23, 15, 7.00, '2026-04-21 13:00:42'),
(548, 52, 'prelim', 146, NULL, 24, 15, 8.00, '2026-04-21 13:00:53'),
(549, 52, 'prelim', 146, NULL, 21, 13, 8.00, '2026-04-21 12:56:01'),
(550, 52, 'prelim', 146, NULL, 18, 13, 9.00, '2026-04-21 12:57:46'),
(551, 52, 'prelim', 146, NULL, 19, 15, 8.00, '2026-04-21 13:01:08'),
(552, 52, 'prelim', 146, NULL, 19, 13, 8.00, '2026-04-21 12:47:54'),
(553, 52, 'prelim', 146, NULL, 19, 16, 6.20, '2026-04-21 12:47:48'),
(554, 52, 'prelim', 147, NULL, 20, 16, 16.90, '2026-04-21 12:36:19'),
(555, 52, 'prelim', 147, NULL, 20, 13, 18.00, '2026-04-21 12:36:56'),
(556, 52, 'prelim', 147, NULL, 27, 13, 20.00, '2026-04-21 12:39:20'),
(557, 52, 'prelim', 147, NULL, 27, 16, 14.80, '2026-04-21 12:39:10'),
(558, 52, 'prelim', 147, NULL, 25, 16, 11.80, '2026-04-21 12:41:27'),
(559, 52, 'prelim', 147, NULL, 25, 13, 18.00, '2026-04-21 12:41:49'),
(560, 52, 'prelim', 147, NULL, 23, 13, 18.00, '2026-04-21 12:44:02'),
(561, 52, 'prelim', 147, NULL, 23, 16, 14.70, '2026-04-21 12:43:46'),
(562, 52, 'prelim', 147, NULL, 24, 16, 10.80, '2026-04-21 12:45:58'),
(563, 52, 'prelim', 147, NULL, 24, 13, 18.00, '2026-04-21 12:45:38'),
(564, 52, 'prelim', 147, NULL, 19, 16, 13.90, '2026-04-21 12:47:48'),
(565, 52, 'prelim', 147, NULL, 19, 13, 18.00, '2026-04-21 12:47:54'),
(566, 52, 'prelim', 147, NULL, 20, 15, 17.00, '2026-04-21 13:00:00'),
(567, 52, 'prelim', 147, NULL, 27, 15, 19.00, '2026-04-21 13:00:13'),
(568, 52, 'prelim', 147, NULL, 25, 15, 19.00, '2026-04-21 13:00:28'),
(569, 52, 'prelim', 147, NULL, 23, 15, 18.00, '2026-04-21 13:00:42'),
(570, 52, 'prelim', 147, NULL, 24, 15, 16.00, '2026-04-21 13:00:53'),
(571, 52, 'prelim', 147, NULL, 19, 15, 16.00, '2026-04-21 13:01:08'),
(572, 52, 'prelim', 147, NULL, 17, 16, 15.80, '2026-04-21 12:50:10'),
(573, 52, 'prelim', 147, NULL, 17, 13, 19.00, '2026-04-21 12:50:12'),
(574, 52, 'prelim', 147, NULL, 26, 13, 19.00, '2026-04-21 12:52:05'),
(575, 52, 'prelim', 147, NULL, 26, 16, 13.60, '2026-04-21 12:51:42'),
(576, 52, 'prelim', 147, NULL, 28, 16, 12.80, '2026-04-21 12:54:45'),
(577, 52, 'prelim', 147, NULL, 28, 13, 18.00, '2026-04-21 12:53:09'),
(578, 52, 'prelim', 147, NULL, 17, 15, 18.00, '2026-04-21 12:59:06'),
(579, 52, 'prelim', 147, NULL, 26, 15, 19.00, '2026-04-21 12:58:58'),
(580, 52, 'prelim', 147, NULL, 28, 15, 17.00, '2026-04-21 12:58:47'),
(581, 52, 'prelim', 147, NULL, 22, 16, 11.70, '2026-04-21 12:54:34'),
(582, 52, 'prelim', 147, NULL, 22, 13, 18.00, '2026-04-21 12:54:51'),
(583, 52, 'prelim', 147, NULL, 22, 15, 18.00, '2026-04-21 12:57:43'),
(584, 52, 'prelim', 147, NULL, 21, 16, 12.80, '2026-04-21 12:56:17'),
(585, 52, 'prelim', 147, NULL, 21, 15, 18.00, '2026-04-21 12:58:28'),
(586, 52, 'prelim', 147, NULL, 21, 13, 18.00, '2026-04-21 12:56:01'),
(587, 52, 'prelim', 147, NULL, 18, 13, 19.00, '2026-04-21 12:57:46'),
(588, 52, 'prelim', 147, NULL, 18, 15, 18.00, '2026-04-21 12:58:06'),
(589, 52, 'prelim', 147, NULL, 18, 16, 13.60, '2026-04-21 12:59:29'),
(590, 52, 'prelim', 148, NULL, 20, 13, 18.00, '2026-04-21 12:36:56'),
(591, 52, 'prelim', 149, NULL, 20, 13, 24.00, '2026-04-21 12:36:56'),
(592, 52, 'prelim', 148, NULL, 20, 16, 15.50, '2026-04-21 12:36:19'),
(593, 52, 'prelim', 148, NULL, 27, 13, 19.00, '2026-04-21 12:39:20'),
(594, 52, 'prelim', 149, NULL, 27, 13, 24.00, '2026-04-21 12:39:20'),
(595, 52, 'prelim', 148, NULL, 27, 16, 12.70, '2026-04-21 12:39:10'),
(596, 52, 'prelim', 148, NULL, 25, 16, 14.70, '2026-04-21 12:41:27'),
(597, 52, 'prelim', 148, NULL, 25, 13, 18.00, '2026-04-21 12:41:49'),
(598, 52, 'prelim', 149, NULL, 25, 13, 22.00, '2026-04-21 12:41:49'),
(599, 52, 'prelim', 148, NULL, 23, 16, 12.50, '2026-04-21 12:43:46'),
(600, 52, 'prelim', 148, NULL, 23, 13, 18.00, '2026-04-21 12:44:02'),
(601, 52, 'prelim', 149, NULL, 23, 13, 22.00, '2026-04-21 12:44:02'),
(602, 52, 'prelim', 148, NULL, 24, 16, 13.00, '2026-04-21 12:45:58'),
(603, 52, 'prelim', 148, NULL, 20, 15, 18.00, '2026-04-21 13:00:00'),
(604, 52, 'prelim', 148, NULL, 27, 15, 19.00, '2026-04-21 13:00:13'),
(605, 52, 'prelim', 148, NULL, 24, 13, 17.00, '2026-04-21 12:45:38'),
(606, 52, 'prelim', 149, NULL, 24, 13, 22.00, '2026-04-21 12:45:38'),
(607, 52, 'prelim', 148, NULL, 25, 15, 19.00, '2026-04-21 13:00:28'),
(608, 52, 'prelim', 148, NULL, 23, 15, 18.00, '2026-04-21 13:00:42'),
(609, 52, 'prelim', 148, NULL, 24, 15, 17.00, '2026-04-21 13:00:53'),
(610, 52, 'prelim', 148, NULL, 19, 16, 17.90, '2026-04-21 12:47:48'),
(611, 52, 'prelim', 148, NULL, 19, 15, 18.00, '2026-04-21 13:01:08'),
(612, 52, 'prelim', 148, NULL, 19, 13, 20.00, '2026-04-21 12:47:54'),
(613, 52, 'prelim', 149, NULL, 19, 13, 23.00, '2026-04-21 12:47:54'),
(614, 52, 'prelim', 148, NULL, 17, 16, 15.60, '2026-04-21 12:50:10'),
(615, 52, 'prelim', 149, NULL, 17, 16, 20.90, '2026-04-21 12:50:10'),
(616, 52, 'prelim', 148, NULL, 17, 15, 19.00, '2026-04-21 12:59:06'),
(617, 52, 'prelim', 148, NULL, 17, 13, 20.00, '2026-04-21 12:50:12'),
(618, 52, 'prelim', 149, NULL, 17, 13, 24.00, '2026-04-21 12:50:12'),
(619, 52, 'prelim', 148, NULL, 26, 15, 20.00, '2026-04-21 12:58:58'),
(620, 52, 'prelim', 148, NULL, 26, 16, 14.60, '2026-04-21 12:51:42'),
(621, 52, 'prelim', 148, NULL, 26, 13, 20.00, '2026-04-21 12:52:06'),
(622, 52, 'prelim', 149, NULL, 26, 13, 24.00, '2026-04-21 12:52:06'),
(623, 52, 'prelim', 148, NULL, 28, 16, 16.70, '2026-04-21 12:54:45'),
(624, 52, 'prelim', 148, NULL, 28, 15, 18.00, '2026-04-21 12:58:47'),
(625, 52, 'prelim', 148, NULL, 28, 13, 19.00, '2026-04-21 12:53:09'),
(626, 52, 'prelim', 149, NULL, 28, 13, 22.00, '2026-04-21 12:53:09'),
(627, 52, 'prelim', 149, NULL, 26, 16, 20.60, '2026-04-21 12:51:42'),
(628, 52, 'prelim', 149, NULL, 28, 16, 19.70, '2026-04-21 12:54:45'),
(629, 52, 'prelim', 148, NULL, 22, 15, 17.00, '2026-04-21 12:57:43'),
(630, 52, 'prelim', 148, NULL, 22, 16, 15.50, '2026-04-21 12:54:34'),
(631, 52, 'prelim', 148, NULL, 22, 13, 18.00, '2026-04-21 12:54:51'),
(632, 52, 'prelim', 149, NULL, 22, 13, 23.00, '2026-04-21 12:54:51'),
(633, 52, 'prelim', 149, NULL, 22, 16, 20.70, '2026-04-21 12:54:34'),
(634, 52, 'prelim', 148, NULL, 21, 15, 18.00, '2026-04-21 12:58:28'),
(635, 52, 'prelim', 148, NULL, 21, 16, 17.70, '2026-04-21 12:56:17'),
(636, 52, 'prelim', 149, NULL, 21, 16, 20.30, '2026-04-21 12:56:17'),
(637, 52, 'prelim', 148, NULL, 21, 13, 18.00, '2026-04-21 12:56:01'),
(638, 52, 'prelim', 149, NULL, 21, 13, 24.00, '2026-04-21 12:56:01'),
(639, 52, 'prelim', 148, NULL, 18, 15, 19.00, '2026-04-21 12:58:06'),
(640, 52, 'prelim', 148, NULL, 18, 13, 20.00, '2026-04-21 12:57:46'),
(641, 52, 'prelim', 149, NULL, 18, 13, 23.00, '2026-04-21 12:57:46'),
(642, 52, 'prelim', 148, NULL, 18, 16, 16.50, '2026-04-21 12:59:29'),
(643, 52, 'prelim', 149, NULL, 18, 16, 20.40, '2026-04-21 12:59:29'),
(644, 52, 'prelim', 149, NULL, 20, 16, 20.70, '2026-04-21 12:36:19'),
(645, 52, 'prelim', 149, NULL, 27, 16, 20.90, '2026-04-21 12:39:10'),
(646, 52, 'prelim', 149, NULL, 25, 16, 20.10, '2026-04-21 12:41:27'),
(647, 52, 'prelim', 149, NULL, 23, 16, 20.50, '2026-04-21 12:43:46'),
(648, 52, 'prelim', 149, NULL, 24, 16, 20.00, '2026-04-21 12:45:58'),
(649, 52, 'prelim', 149, NULL, 19, 16, 20.50, '2026-04-21 12:47:48'),
(650, 52, 'prelim', 150, NULL, 20, 16, 17.70, '2026-04-21 12:36:19'),
(651, 52, 'prelim', 150, NULL, 20, 13, 21.00, '2026-04-21 12:36:56'),
(652, 52, 'prelim', 150, NULL, 27, 16, 17.90, '2026-04-21 12:39:10'),
(653, 52, 'prelim', 150, NULL, 27, 13, 20.00, '2026-04-21 12:39:20'),
(654, 52, 'prelim', 150, NULL, 25, 16, 20.10, '2026-04-21 12:41:27'),
(655, 52, 'prelim', 150, NULL, 25, 13, 24.00, '2026-04-21 12:41:49'),
(656, 52, 'prelim', 150, NULL, 23, 16, 21.70, '2026-04-21 12:43:46'),
(657, 52, 'prelim', 150, NULL, 23, 13, 23.00, '2026-04-21 12:44:02'),
(658, 52, 'prelim', 150, NULL, 24, 16, 14.50, '2026-04-21 12:45:58'),
(659, 52, 'prelim', 150, NULL, 24, 13, 21.00, '2026-04-21 12:45:38'),
(660, 52, 'prelim', 149, NULL, 17, 15, 24.00, '2026-04-21 12:59:06'),
(661, 52, 'prelim', 150, NULL, 19, 16, 20.00, '2026-04-21 12:47:48'),
(662, 52, 'prelim', 150, NULL, 19, 13, 21.00, '2026-04-21 12:47:54'),
(663, 52, 'prelim', 149, NULL, 26, 15, 23.00, '2026-04-21 12:58:58'),
(664, 52, 'prelim', 149, NULL, 28, 15, 21.00, '2026-04-21 12:58:47'),
(665, 52, 'prelim', 149, NULL, 22, 15, 22.00, '2026-04-21 12:57:43'),
(666, 52, 'prelim', 149, NULL, 21, 15, 22.00, '2026-04-21 12:58:28'),
(667, 52, 'prelim', 149, NULL, 18, 15, 24.00, '2026-04-21 12:58:06'),
(668, 52, 'prelim', 150, NULL, 17, 16, 17.50, '2026-04-21 12:50:10'),
(669, 52, 'prelim', 150, NULL, 17, 13, 20.00, '2026-04-21 12:50:12'),
(670, 52, 'prelim', 150, NULL, 26, 16, 15.60, '2026-04-21 12:51:42'),
(671, 52, 'prelim', 150, NULL, 26, 13, 21.00, '2026-04-21 12:52:06'),
(672, 52, 'prelim', 150, NULL, 28, 16, 21.40, '2026-04-21 12:54:45'),
(673, 52, 'prelim', 150, NULL, 28, 13, 20.00, '2026-04-21 12:53:09'),
(674, 52, 'prelim', 149, NULL, 20, 15, 24.00, '2026-04-21 13:00:00'),
(675, 52, 'prelim', 149, NULL, 27, 15, 22.00, '2026-04-21 13:00:13'),
(676, 52, 'prelim', 150, NULL, 22, 16, 23.70, '2026-04-21 12:54:34'),
(677, 52, 'prelim', 150, NULL, 22, 13, 23.00, '2026-04-21 12:54:51'),
(678, 52, 'prelim', 149, NULL, 25, 15, 23.00, '2026-04-21 13:00:28'),
(679, 52, 'prelim', 149, NULL, 23, 15, 22.00, '2026-04-21 13:00:42'),
(680, 52, 'prelim', 149, NULL, 24, 15, 20.00, '2026-04-21 13:00:53'),
(681, 52, 'prelim', 149, NULL, 19, 15, 23.00, '2026-04-21 13:01:08'),
(682, 52, 'prelim', 150, NULL, 21, 13, 20.00, '2026-04-21 12:56:01'),
(683, 52, 'prelim', 150, NULL, 21, 16, 15.90, '2026-04-21 12:56:17'),
(684, 52, 'prelim', 150, NULL, 22, 15, 23.00, '2026-04-21 12:57:43'),
(685, 52, 'prelim', 150, NULL, 18, 13, 20.00, '2026-04-21 12:57:46'),
(686, 52, 'prelim', 150, NULL, 18, 15, 21.00, '2026-04-21 12:58:06'),
(687, 52, 'prelim', 150, NULL, 21, 15, 22.00, '2026-04-21 12:58:28'),
(688, 52, 'prelim', 150, NULL, 28, 15, 21.00, '2026-04-21 12:58:47'),
(689, 52, 'prelim', 150, NULL, 26, 15, 22.00, '2026-04-21 12:58:58'),
(690, 52, 'prelim', 150, NULL, 17, 15, 22.00, '2026-04-21 12:59:06'),
(691, 52, 'prelim', 150, NULL, 18, 16, 15.70, '2026-04-21 12:59:29'),
(692, 52, 'prelim', 150, NULL, 20, 15, 22.00, '2026-04-21 13:00:00'),
(693, 52, 'prelim', 150, NULL, 27, 15, 18.00, '2026-04-21 13:00:13'),
(694, 52, 'prelim', 150, NULL, 25, 15, 23.00, '2026-04-21 13:00:28'),
(695, 52, 'prelim', 150, NULL, 23, 15, 22.00, '2026-04-21 13:00:42'),
(696, 52, 'prelim', 150, NULL, 24, 15, 23.00, '2026-04-21 13:00:53'),
(697, 52, 'prelim', 150, NULL, 19, 15, 21.00, '2026-04-21 13:01:08'),
(698, 52, 'final', 144, NULL, 20, 16, 32.70, '2026-04-21 13:36:27'),
(699, 52, 'final', 145, NULL, 20, 16, 55.80, '2026-04-21 13:36:27'),
(700, 52, 'final', 144, NULL, 25, 16, 27.80, '2026-04-21 13:39:32'),
(701, 52, 'final', 145, NULL, 25, 16, 40.70, '2026-04-21 13:39:32'),
(702, 52, 'final', 144, NULL, 20, 15, 38.00, '2026-04-21 13:42:54'),
(703, 52, 'final', 145, NULL, 20, 15, 57.00, '2026-04-21 13:42:54'),
(704, 52, 'final', 144, NULL, 25, 15, 34.00, '2026-04-21 13:39:52'),
(705, 52, 'final', 145, NULL, 25, 15, 52.00, '2026-04-21 13:39:52'),
(706, 52, 'final', 144, NULL, 19, 16, 26.70, '2026-04-21 13:42:52'),
(707, 52, 'final', 145, NULL, 19, 16, 48.60, '2026-04-21 13:42:52'),
(708, 52, 'final', 144, NULL, 20, 13, 35.00, '2026-04-21 13:42:39'),
(709, 52, 'final', 145, NULL, 20, 13, 56.00, '2026-04-21 13:42:39'),
(710, 52, 'final', 144, NULL, 19, 15, 36.00, '2026-04-21 13:42:45'),
(711, 52, 'final', 145, NULL, 19, 15, 53.00, '2026-04-21 13:42:45'),
(712, 52, 'final', 144, NULL, 25, 13, 36.00, '2026-04-21 13:42:58'),
(713, 52, 'final', 145, NULL, 25, 13, 54.00, '2026-04-21 13:42:58'),
(714, 52, 'final', 144, NULL, 19, 13, 34.00, '2026-04-21 13:43:14'),
(715, 52, 'final', 145, NULL, 19, 13, 55.00, '2026-04-21 13:43:14'),
(716, 52, 'final', 144, NULL, 17, 16, 27.60, '2026-04-21 13:45:38'),
(717, 52, 'final', 145, NULL, 17, 16, 50.80, '2026-04-21 13:45:38'),
(718, 52, 'final', 144, NULL, 17, 15, 30.00, '2026-04-21 13:46:32'),
(719, 52, 'final', 145, NULL, 17, 15, 57.00, '2026-04-21 13:46:32'),
(720, 52, 'final', 144, NULL, 26, 16, 25.60, '2026-04-21 13:49:32'),
(721, 52, 'final', 144, NULL, 26, 15, 32.00, '2026-04-21 13:48:44'),
(722, 52, 'final', 145, NULL, 26, 15, 55.00, '2026-04-21 13:48:44'),
(723, 52, 'final', 145, NULL, 26, 16, 44.90, '2026-04-21 13:49:32'),
(724, 52, 'final', 144, NULL, 22, 16, 26.70, '2026-04-21 13:51:24'),
(725, 52, 'final', 145, NULL, 22, 16, 45.50, '2026-04-21 13:51:24'),
(726, 52, 'final', 144, NULL, 17, 13, 34.00, '2026-04-21 13:51:02'),
(727, 52, 'final', 145, NULL, 17, 13, 56.00, '2026-04-21 13:51:02'),
(728, 52, 'final', 144, NULL, 26, 13, 33.00, '2026-04-21 13:51:16'),
(729, 52, 'final', 145, NULL, 26, 13, 57.00, '2026-04-21 13:51:16'),
(730, 52, 'final', 144, NULL, 22, 15, 30.00, '2026-04-21 13:51:22'),
(731, 52, 'final', 145, NULL, 22, 15, 56.00, '2026-04-21 13:51:22'),
(732, 52, 'final', 144, NULL, 22, 13, 35.00, '2026-04-21 13:51:33'),
(733, 52, 'final', 145, NULL, 22, 13, 54.00, '2026-04-21 13:51:33');

-- --------------------------------------------------------

--
-- Table structure for table `pageant_top3`
--

CREATE TABLE `pageant_top3` (
  `top3_id` int(11) NOT NULL,
  `event_id` int(11) NOT NULL,
  `student_id` int(11) DEFAULT NULL,
  `team_id` int(11) DEFAULT NULL,
  `gender` varchar(20) DEFAULT 'Female',
  `final_score` decimal(10,4) DEFAULT 0.0000,
  `prelim_score` decimal(10,4) DEFAULT 0.0000,
  `rank_in_gender` int(11) NOT NULL COMMENT '1=1st, 2=2nd, 3=3rd',
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `pageant_top3`
--

INSERT INTO `pageant_top3` (`top3_id`, `event_id`, `student_id`, `team_id`, `gender`, `final_score`, `prelim_score`, `rank_in_gender`, `created_at`) VALUES
(2, 20, 4, 5, 'Male', 82.5000, 62.5000, 1, '2026-03-27 15:25:30'),
(3, 20, 2, 8, 'Male', 78.0000, 82.5000, 2, '2026-03-27 15:25:30'),
(4, 20, 3, 7, 'Male', 74.0000, 67.5000, 3, '2026-03-27 15:25:30'),
(5, 22, 6, NULL, 'Female', 91.6700, 84.3333, 1, '2026-03-28 05:01:17'),
(6, 22, 3, 7, 'Male', 95.0000, 92.3333, 1, '2026-03-28 05:01:17'),
(7, 22, 1, NULL, 'Male', 93.6700, 83.0000, 2, '2026-03-28 05:01:17'),
(8, 22, 2, 8, 'Male', 90.0000, 85.6667, 3, '2026-03-28 05:01:17'),
(9, 25, 15, NULL, 'Female', 48.0000, 40.0000, 1, '2026-04-05 06:14:32'),
(10, 25, 14, 6, 'Female', 30.0000, 85.0000, 2, '2026-04-05 06:14:32'),
(11, 25, 11, NULL, 'Female', 30.0000, 73.0000, 3, '2026-04-05 06:14:32'),
(12, 25, 4, 5, 'Male', 10.0000, 80.0000, 1, '2026-04-05 06:14:32'),
(13, 25, 3, 7, 'Male', 10.0000, 80.0000, 2, '2026-04-05 06:14:32'),
(14, 25, 5, NULL, 'Male', 10.0000, 90.0000, 3, '2026-04-05 06:14:32'),
(15, 47, 18, NULL, 'Female', 93.0000, 90.0000, 1, '2026-04-16 16:20:00'),
(16, 47, 17, NULL, 'Female', 91.0000, 88.0000, 2, '2026-04-16 16:20:00'),
(17, 47, 28, NULL, 'Female', 89.0000, 92.0000, 3, '2026-04-16 16:20:00'),
(18, 47, 19, NULL, 'Male', 93.0000, 92.0000, 1, '2026-04-16 16:20:00'),
(19, 47, 23, NULL, 'Male', 92.0000, 88.0000, 2, '2026-04-16 16:20:00'),
(20, 47, 27, NULL, 'Male', 91.0000, 93.0000, 3, '2026-04-16 16:20:00'),
(21, 48, 22, NULL, 'Female', 93.0000, 98.0000, 1, '2026-04-17 16:02:08'),
(22, 48, 26, 8, 'Female', 92.0000, 91.0000, 2, '2026-04-17 16:02:08'),
(23, 48, 21, NULL, 'Female', 90.0000, 95.0000, 3, '2026-04-17 16:02:08'),
(24, 48, 19, NULL, 'Male', 94.0000, 91.0000, 1, '2026-04-17 16:02:08'),
(25, 48, 20, 7, 'Male', 94.0000, 95.0000, 2, '2026-04-17 16:02:08'),
(26, 48, 23, NULL, 'Male', 92.0000, 92.0000, 3, '2026-04-17 16:02:08'),
(33, 52, 17, NULL, 'Female', 85.1300, 87.5000, 1, '2026-04-21 13:51:33'),
(34, 52, 26, NULL, 'Female', 82.5000, 85.7000, 2, '2026-04-21 13:51:33'),
(35, 52, 22, NULL, 'Female', 82.4000, 84.9333, 3, '2026-04-21 13:51:33'),
(36, 52, 20, NULL, 'Male', 91.5000, 86.3000, 1, '2026-04-21 13:51:33'),
(37, 52, 19, NULL, 'Male', 84.4300, 84.8333, 2, '2026-04-21 13:51:33'),
(38, 52, 25, NULL, 'Male', 81.5000, 84.7333, 3, '2026-04-21 13:51:33');

-- --------------------------------------------------------

--
-- Table structure for table `pageant_top5`
--

CREATE TABLE `pageant_top5` (
  `top5_id` int(11) NOT NULL,
  `event_id` int(11) NOT NULL,
  `student_id` int(11) DEFAULT NULL,
  `team_id` int(11) DEFAULT NULL,
  `gender` enum('Male','Female','Other') NOT NULL DEFAULT 'Female',
  `prelim_score` decimal(10,4) DEFAULT 0.0000,
  `rank_in_gender` tinyint(4) DEFAULT 0,
  `promoted_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `pageant_top5`
--

INSERT INTO `pageant_top5` (`top5_id`, `event_id`, `student_id`, `team_id`, `gender`, `prelim_score`, `rank_in_gender`, `promoted_at`) VALUES
(94, 52, 17, NULL, 'Female', 87.5000, 1, '2026-04-21 13:01:09'),
(95, 52, 26, NULL, 'Female', 85.7000, 2, '2026-04-21 13:01:09'),
(96, 52, 22, NULL, 'Female', 84.9333, 3, '2026-04-21 13:01:09'),
(97, 52, 20, NULL, 'Male', 86.3000, 1, '2026-04-21 13:01:09'),
(98, 52, 19, NULL, 'Male', 84.8333, 2, '2026-04-21 13:01:09'),
(99, 52, 25, NULL, 'Male', 84.7333, 3, '2026-04-21 13:01:09');

-- --------------------------------------------------------

--
-- Table structure for table `results_archive`
--

CREATE TABLE `results_archive` (
  `archive_id` int(11) NOT NULL,
  `intrams_year` year(4) NOT NULL,
  `event_id` int(11) DEFAULT NULL,
  `event_name` varchar(150) NOT NULL,
  `category` enum('Sports','Socio-Cultural','Pageant') NOT NULL,
  `team_id` int(11) DEFAULT NULL,
  `team_name` varchar(100) NOT NULL,
  `student_id` int(11) DEFAULT NULL,
  `student_name` varchar(100) DEFAULT NULL,
  `rank_place` tinyint(4) NOT NULL,
  `points_awarded` int(11) DEFAULT 0,
  `archived_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `scores`
--

CREATE TABLE `scores` (
  `score_id` int(11) NOT NULL,
  `event_id` int(11) NOT NULL,
  `team_id` int(11) DEFAULT NULL,
  `student_id` int(11) DEFAULT NULL,
  `dept_slot` tinyint(4) DEFAULT 1,
  `participant_type` enum('team','student') NOT NULL DEFAULT 'team',
  `raw_score` decimal(10,2) DEFAULT 0.00,
  `opponent_id` int(11) DEFAULT NULL,
  `opponent_score` decimal(10,2) DEFAULT NULL,
  `rank_place` tinyint(4) DEFAULT NULL,
  `points_awarded` int(11) DEFAULT 0,
  `remarks` text DEFAULT NULL,
  `recorded_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `scores`
--

INSERT INTO `scores` (`score_id`, `event_id`, `team_id`, `student_id`, `dept_slot`, `participant_type`, `raw_score`, `opponent_id`, `opponent_score`, `rank_place`, `points_awarded`, `remarks`, `recorded_by`, `created_at`, `updated_at`) VALUES
(100, 43, 6, NULL, 1, 'team', 91.60, NULL, NULL, 4, 1, '', 1, '2026-04-20 14:13:42', '2026-04-20 14:13:42'),
(101, 43, 8, NULL, 1, 'team', 94.00, NULL, NULL, 3, 2, '', 1, '2026-04-20 14:14:48', '2026-04-20 14:14:48'),
(102, 43, 7, NULL, 1, 'team', 94.50, NULL, NULL, 2, 3, '', 1, '2026-04-20 14:15:09', '2026-04-20 14:15:09'),
(104, 40, 5, NULL, 1, 'team', 87.90, NULL, NULL, 3, 2, '', 1, '2026-04-20 14:23:36', '2026-04-20 14:33:22'),
(105, 43, 5, NULL, 1, 'team', 95.50, NULL, NULL, 1, 4, '', 1, '2026-04-20 14:28:27', '2026-04-20 14:28:27'),
(106, 41, 8, NULL, 1, 'team', 86.00, NULL, NULL, 4, 1, '', 1, '2026-04-20 14:29:47', '2026-04-20 14:29:47'),
(107, 41, 6, NULL, 1, 'team', 88.23, NULL, NULL, 2, 3, '', 1, '2026-04-20 14:30:08', '2026-04-20 14:30:08'),
(108, 41, 7, NULL, 1, 'team', 86.17, NULL, NULL, 3, 2, '', 1, '2026-04-20 14:30:39', '2026-04-20 14:30:39'),
(109, 41, 5, NULL, 1, 'team', 90.40, NULL, NULL, 1, 4, '', 1, '2026-04-20 14:30:56', '2026-04-20 14:30:56'),
(110, 40, 8, NULL, 1, 'team', 88.30, NULL, NULL, 2, 3, '', 1, '2026-04-20 14:33:52', '2026-04-20 14:33:52'),
(111, 40, 7, NULL, 1, 'team', 91.60, NULL, NULL, 1, 4, '', 1, '2026-04-20 14:34:07', '2026-04-20 14:34:07'),
(112, 40, 6, NULL, 1, 'team', 86.90, NULL, NULL, 4, 1, '', 1, '2026-04-20 14:34:21', '2026-04-20 14:34:21'),
(113, 52, NULL, 24, 1, 'student', 78.60, NULL, NULL, 6, 0, 'Pageant-Prelim', NULL, '2026-04-21 11:09:27', '2026-04-21 13:01:09'),
(114, 52, NULL, 21, 1, 'student', 82.17, NULL, NULL, 6, 0, 'Pageant-Prelim', NULL, '2026-04-21 11:09:27', '2026-04-21 13:01:09'),
(115, 52, NULL, 23, 1, 'student', 84.20, NULL, NULL, 4, 1, 'Pageant-Prelim', NULL, '2026-04-21 11:09:27', '2026-04-21 13:51:33'),
(116, 52, NULL, 22, 1, 'student', 82.40, NULL, NULL, 3, 2, 'Pageant-Final', NULL, '2026-04-21 11:09:27', '2026-04-21 13:51:33'),
(117, 52, NULL, 20, 1, 'student', 91.50, NULL, NULL, 1, 4, 'Pageant-Final', NULL, '2026-04-21 11:09:27', '2026-04-21 13:51:33'),
(118, 52, NULL, 17, 1, 'student', 85.13, NULL, NULL, 1, 4, 'Pageant-Final', NULL, '2026-04-21 11:09:27', '2026-04-21 13:51:33'),
(119, 52, NULL, 18, 1, 'student', 84.67, NULL, NULL, 4, 1, 'Pageant-Prelim', NULL, '2026-04-21 11:09:27', '2026-04-21 13:51:33'),
(120, 52, NULL, 19, 1, 'student', 84.43, NULL, NULL, 2, 3, 'Pageant-Final', NULL, '2026-04-21 11:09:27', '2026-04-21 13:51:33'),
(121, 52, NULL, 26, 1, 'student', 82.50, NULL, NULL, 2, 3, 'Pageant-Final', NULL, '2026-04-21 11:09:27', '2026-04-21 13:51:33'),
(122, 52, NULL, 27, 1, 'student', 83.40, NULL, NULL, 5, 0, 'Pageant-Prelim', NULL, '2026-04-21 11:09:27', '2026-04-21 13:01:09'),
(123, 52, NULL, 28, 1, 'student', 82.50, NULL, NULL, 5, 0, 'Pageant-Prelim', NULL, '2026-04-21 11:09:27', '2026-04-21 13:01:09'),
(124, 52, NULL, 25, 1, 'student', 81.50, NULL, NULL, 3, 2, 'Pageant-Final', NULL, '2026-04-21 11:09:27', '2026-04-21 13:51:33'),
(125, 37, 5, NULL, 1, 'team', 84.40, NULL, NULL, 4, 1, '', 1, '2026-04-22 00:52:58', '2026-04-22 00:54:31'),
(126, 37, 8, NULL, 1, 'team', 87.90, NULL, NULL, 3, 2, '', 1, '2026-04-22 00:53:14', '2026-04-22 00:53:14'),
(127, 37, 7, NULL, 1, 'team', 90.80, NULL, NULL, 2, 3, '', 1, '2026-04-22 00:53:34', '2026-04-22 00:53:34'),
(128, 37, 6, NULL, 1, 'team', 95.70, NULL, NULL, 1, 4, '', 1, '2026-04-22 00:53:56', '2026-04-22 00:54:07'),
(129, 30, 5, NULL, 1, 'team', 90.30, NULL, NULL, 1, 4, '', 1, '2026-04-22 00:57:28', '2026-04-22 00:57:28'),
(130, 30, 8, NULL, 1, 'team', 83.00, NULL, NULL, 4, 1, '', 1, '2026-04-22 00:57:50', '2026-04-22 00:57:50'),
(131, 30, 7, NULL, 1, 'team', 86.60, NULL, NULL, 3, 2, '', 1, '2026-04-22 00:58:26', '2026-04-22 00:58:26'),
(132, 30, 6, NULL, 1, 'team', 87.66, NULL, NULL, 2, 3, '', 1, '2026-04-22 00:58:53', '2026-04-22 00:58:53');

-- --------------------------------------------------------

--
-- Table structure for table `students`
--

CREATE TABLE `students` (
  `student_id` int(11) NOT NULL,
  `student_number` varchar(20) DEFAULT NULL,
  `full_name` varchar(100) NOT NULL,
  `year_level` tinyint(4) DEFAULT 1,
  `section` varchar(10) DEFAULT 'A',
  `gender` enum('Male','Female','Other') DEFAULT 'Female',
  `team_id` int(11) DEFAULT NULL,
  `photo_path` varchar(255) DEFAULT NULL,
  `candidate_no` tinyint(4) DEFAULT NULL COMMENT 'Pageant candidate number (manually assigned)',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `students`
--

INSERT INTO `students` (`student_id`, `student_number`, `full_name`, `year_level`, `section`, `gender`, `team_id`, `photo_path`, `candidate_no`, `created_at`) VALUES
(17, '', 'Micka Jane Fernandez', 1, 'A', 'Female', 7, 'contestant_1776337893_384.jpeg', 1, '2026-04-16 03:44:18'),
(18, '', 'Precious Rivera', 2, 'A', 'Female', 7, 'contestant_1776337952_957.jpeg', 6, '2026-04-16 03:45:11'),
(19, '', 'Zeus Marion Cabugon', 2, 'A', 'Male', 7, 'contestant_1776331721_160.jpg', 6, '2026-04-16 03:45:33'),
(20, '', 'Jb Christian A. Benjamin', 3, 'A', 'Male', 7, 'contestant_1776331542_519.jpg', 1, '2026-04-16 03:45:50'),
(21, '', 'Candy Candido', 2, 'A', 'Female', 6, 'contestant_1776337972_382.jpeg', 5, '2026-04-16 03:51:34'),
(22, '', 'Rochelle Lamug', 1, 'A', 'Female', 6, 'contestant_1776337997_311.jpeg', 4, '2026-04-16 03:51:56'),
(23, '', 'King Darren Saturio', 1, 'A', 'Male', 6, 'contestant_1776331678_558.jpg', 4, '2026-04-16 03:52:12'),
(24, '', 'Alexis Valdez', 1, 'A', 'Male', 6, 'contestant_1776331695_713.jpg', 5, '2026-04-16 03:52:22'),
(25, '', 'Rod Agustin', 2, 'A', 'Male', 8, 'contestant_1776331653_560.jpg', 3, '2026-04-16 08:44:40'),
(26, '', 'Adeline Espartero', 2, 'A', 'Female', 8, 'contestant_1776337917_710.jpeg', 2, '2026-04-16 08:45:47'),
(27, '', 'Marc Jerich', 1, 'A', 'Male', 8, 'contestant_1776331629_992.jpg', 2, '2026-04-16 08:49:10'),
(28, '', 'Princess', 1, 'A', 'Female', 8, 'contestant_1776337940_868.jpeg', 3, '2026-04-16 08:52:32');

-- --------------------------------------------------------

--
-- Table structure for table `system_settings`
--

CREATE TABLE `system_settings` (
  `setting_key` varchar(60) NOT NULL,
  `setting_value` text NOT NULL DEFAULT '',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `system_settings`
--

INSERT INTO `system_settings` (`setting_key`, `setting_value`, `updated_at`) VALUES
('base_url', 'http://localhost/intrams', '2026-03-21 11:00:50'),
('countdown_event_id', '52', '2026-04-19 02:19:59'),
('event_mode', '', '2026-03-27 03:08:06'),
('event_subtitle', '', '2026-03-21 11:00:50'),
('event_title', 'STUDENTS\' FESTIVAL', '2026-03-26 04:39:53'),
('pageant_finals_top_n', '3', '2026-04-21 12:22:36'),
('school_name', 'Isabela State University', '2026-03-21 11:00:50'),
('school_short', 'ISU', '2026-03-21 11:00:50'),
('site_name', 'ISU Intrams Tabulation', '2026-03-21 11:00:50'),
('site_year', '2026', '2026-03-23 13:42:35'),
('socio_ranking_mode', 'points', '2026-04-15 08:28:25'),
('sports_ranking_mode', 'medal', '2026-03-30 12:14:08'),
('system_mode', 'socio_pageant', '2026-04-03 06:58:57'),
('term_coach', 'Coach', '2026-03-25 06:39:00'),
('term_contestant', 'Contestant', '2026-03-25 06:39:00'),
('term_team', 'College', '2026-03-25 06:39:00'),
('term_teams', 'Colleges', '2026-03-25 06:39:00');

-- --------------------------------------------------------

--
-- Table structure for table `teams`
--

CREATE TABLE `teams` (
  `team_id` int(11) NOT NULL,
  `team_name` varchar(100) NOT NULL,
  `team_color` varchar(7) DEFAULT '#16a34a',
  `logo_path` varchar(255) DEFAULT NULL,
  `coach_name` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `teams`
--

INSERT INTO `teams` (`team_id`, `team_name`, `team_color`, `logo_path`, `coach_name`, `created_at`) VALUES
(5, 'AgDep', '#16a34a', 'team_agri_1774427610.png', '', '2026-03-25 08:33:31'),
(6, 'ICTD', '#a3009e', 'team_bsit_1774427709.png', '', '2026-03-25 08:35:09'),
(7, 'CEd', '#005ec2', 'team_educ_1774427779.png', '', '2026-03-25 08:36:19'),
(8, 'CCJE', '#ff0000', 'team_crim_1774427892.png', '', '2026-03-25 08:37:34');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `user_id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `role` enum('superadmin','moderator','pageant_judge') DEFAULT 'moderator',
  `email` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`user_id`, `username`, `password`, `full_name`, `role`, `email`, `created_at`) VALUES
(1, 'admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'System Administrator', 'superadmin', 'admin@isu.edu.ph', '2026-03-21 11:00:50'),
(13, 'judge1', '$2y$10$5Ty5qDwgLXO.M5b0tIdKdudzlJdWFPp2A9CzheqoGOQeC2c5c7Snq', 'judges 1', 'pageant_judge', 'admin@bpls.gov.ph', '2026-04-16 13:04:56'),
(14, 'julliana', '$2y$10$RyE2Ngx0fXyVyY74eHlBeuQL6BzBNOxEVCeCWq56IX8P6W1Ds5E6G', 'Julliana', 'moderator', 'johnponciano05@gmail.com', '2026-04-18 11:05:54'),
(15, 'judge2', '$2y$10$9SWVgNWKvpn5DYq6xMCuTOXgrQPP6Q7KTevdo1pztVGXajDbOyxOW', 'judge2', 'pageant_judge', 'admin@bpls.gov.ph', '2026-04-18 14:45:48'),
(16, 'judge3', '$2y$10$7JT1M.lz9HNLSrjAyo0HpeZkzSc/A8yQpKn8dZvDsKMBMrcr5X4IO', 'judge 3', 'pageant_judge', 'admin@bpls.gov.ph', '2026-04-18 14:46:25');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `events`
--
ALTER TABLE `events`
  ADD PRIMARY KEY (`event_id`);

--
-- Indexes for table `event_points`
--
ALTER TABLE `event_points`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_ep` (`event_id`,`rank_place`);

--
-- Indexes for table `event_registrations`
--
ALTER TABLE `event_registrations`
  ADD PRIMARY KEY (`reg_id`),
  ADD UNIQUE KEY `uk_dept_slot` (`event_id`,`team_id`,`dept_slot`),
  ADD UNIQUE KEY `uk_stu_evt` (`event_id`,`student_id`),
  ADD KEY `fk_er_team` (`team_id`),
  ADD KEY `fk_er_student` (`student_id`);

--
-- Indexes for table `judge_events`
--
ALTER TABLE `judge_events`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_je` (`judge_id`,`event_id`),
  ADD KEY `event_id` (`event_id`);

--
-- Indexes for table `leaderboard_cache`
--
ALTER TABLE `leaderboard_cache`
  ADD PRIMARY KEY (`team_id`);

--
-- Indexes for table `pageant_criteria`
--
ALTER TABLE `pageant_criteria`
  ADD PRIMARY KEY (`criteria_id`),
  ADD KEY `event_id` (`event_id`);

--
-- Indexes for table `pageant_scores`
--
ALTER TABLE `pageant_scores`
  ADD PRIMARY KEY (`ps_id`),
  ADD KEY `criteria_id` (`criteria_id`),
  ADD KEY `team_id` (`team_id`),
  ADD KEY `student_id` (`student_id`),
  ADD KEY `judge_id` (`judge_id`),
  ADD KEY `idx_ps_team` (`event_id`,`phase_type`,`criteria_id`,`team_id`,`judge_id`),
  ADD KEY `idx_ps_student` (`event_id`,`phase_type`,`criteria_id`,`student_id`,`judge_id`);

--
-- Indexes for table `pageant_top3`
--
ALTER TABLE `pageant_top3`
  ADD PRIMARY KEY (`top3_id`),
  ADD UNIQUE KEY `uq_top3_evt_stu` (`event_id`,`student_id`),
  ADD UNIQUE KEY `uq_top3_evt_team` (`event_id`,`team_id`);

--
-- Indexes for table `pageant_top5`
--
ALTER TABLE `pageant_top5`
  ADD PRIMARY KEY (`top5_id`),
  ADD UNIQUE KEY `uk_top5_student` (`event_id`,`student_id`),
  ADD UNIQUE KEY `uk_top5_team` (`event_id`,`team_id`),
  ADD KEY `student_id` (`student_id`),
  ADD KEY `team_id` (`team_id`);

--
-- Indexes for table `results_archive`
--
ALTER TABLE `results_archive`
  ADD PRIMARY KEY (`archive_id`),
  ADD KEY `idx_year` (`intrams_year`),
  ADD KEY `idx_year_cat` (`intrams_year`,`category`),
  ADD KEY `team_id` (`team_id`),
  ADD KEY `student_id` (`student_id`);

--
-- Indexes for table `scores`
--
ALTER TABLE `scores`
  ADD PRIMARY KEY (`score_id`),
  ADD UNIQUE KEY `uk_stu_score` (`event_id`,`student_id`),
  ADD KEY `fk_sc_team` (`team_id`),
  ADD KEY `fk_sc_student` (`student_id`),
  ADD KEY `fk_sc_opponent` (`opponent_id`);

--
-- Indexes for table `students`
--
ALTER TABLE `students`
  ADD PRIMARY KEY (`student_id`),
  ADD KEY `team_id` (`team_id`);

--
-- Indexes for table `system_settings`
--
ALTER TABLE `system_settings`
  ADD PRIMARY KEY (`setting_key`);

--
-- Indexes for table `teams`
--
ALTER TABLE `teams`
  ADD PRIMARY KEY (`team_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `events`
--
ALTER TABLE `events`
  MODIFY `event_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=55;

--
-- AUTO_INCREMENT for table `event_points`
--
ALTER TABLE `event_points`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=506;

--
-- AUTO_INCREMENT for table `event_registrations`
--
ALTER TABLE `event_registrations`
  MODIFY `reg_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=346;

--
-- AUTO_INCREMENT for table `judge_events`
--
ALTER TABLE `judge_events`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=80;

--
-- AUTO_INCREMENT for table `pageant_criteria`
--
ALTER TABLE `pageant_criteria`
  MODIFY `criteria_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=151;

--
-- AUTO_INCREMENT for table `pageant_scores`
--
ALTER TABLE `pageant_scores`
  MODIFY `ps_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=734;

--
-- AUTO_INCREMENT for table `pageant_top3`
--
ALTER TABLE `pageant_top3`
  MODIFY `top3_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=39;

--
-- AUTO_INCREMENT for table `pageant_top5`
--
ALTER TABLE `pageant_top5`
  MODIFY `top5_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=100;

--
-- AUTO_INCREMENT for table `results_archive`
--
ALTER TABLE `results_archive`
  MODIFY `archive_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=40;

--
-- AUTO_INCREMENT for table `scores`
--
ALTER TABLE `scores`
  MODIFY `score_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=133;

--
-- AUTO_INCREMENT for table `students`
--
ALTER TABLE `students`
  MODIFY `student_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=29;

--
-- AUTO_INCREMENT for table `teams`
--
ALTER TABLE `teams`
  MODIFY `team_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `event_points`
--
ALTER TABLE `event_points`
  ADD CONSTRAINT `event_points_ibfk_1` FOREIGN KEY (`event_id`) REFERENCES `events` (`event_id`) ON DELETE CASCADE;

--
-- Constraints for table `event_registrations`
--
ALTER TABLE `event_registrations`
  ADD CONSTRAINT `fk_er_event` FOREIGN KEY (`event_id`) REFERENCES `events` (`event_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_er_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_er_team` FOREIGN KEY (`team_id`) REFERENCES `teams` (`team_id`) ON DELETE CASCADE;

--
-- Constraints for table `judge_events`
--
ALTER TABLE `judge_events`
  ADD CONSTRAINT `judge_events_ibfk_1` FOREIGN KEY (`judge_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `judge_events_ibfk_2` FOREIGN KEY (`event_id`) REFERENCES `events` (`event_id`) ON DELETE CASCADE;

--
-- Constraints for table `leaderboard_cache`
--
ALTER TABLE `leaderboard_cache`
  ADD CONSTRAINT `leaderboard_cache_ibfk_1` FOREIGN KEY (`team_id`) REFERENCES `teams` (`team_id`) ON DELETE CASCADE;

--
-- Constraints for table `pageant_criteria`
--
ALTER TABLE `pageant_criteria`
  ADD CONSTRAINT `pageant_criteria_ibfk_1` FOREIGN KEY (`event_id`) REFERENCES `events` (`event_id`) ON DELETE CASCADE;

--
-- Constraints for table `pageant_scores`
--
ALTER TABLE `pageant_scores`
  ADD CONSTRAINT `pageant_scores_ibfk_1` FOREIGN KEY (`event_id`) REFERENCES `events` (`event_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `pageant_scores_ibfk_2` FOREIGN KEY (`criteria_id`) REFERENCES `pageant_criteria` (`criteria_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `pageant_scores_ibfk_3` FOREIGN KEY (`team_id`) REFERENCES `teams` (`team_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `pageant_scores_ibfk_4` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `pageant_scores_ibfk_5` FOREIGN KEY (`judge_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `pageant_top5`
--
ALTER TABLE `pageant_top5`
  ADD CONSTRAINT `pageant_top5_ibfk_1` FOREIGN KEY (`event_id`) REFERENCES `events` (`event_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `pageant_top5_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `pageant_top5_ibfk_3` FOREIGN KEY (`team_id`) REFERENCES `teams` (`team_id`) ON DELETE CASCADE;

--
-- Constraints for table `results_archive`
--
ALTER TABLE `results_archive`
  ADD CONSTRAINT `results_archive_ibfk_1` FOREIGN KEY (`team_id`) REFERENCES `teams` (`team_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `results_archive_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE SET NULL;

--
-- Constraints for table `scores`
--
ALTER TABLE `scores`
  ADD CONSTRAINT `fk_sc_event` FOREIGN KEY (`event_id`) REFERENCES `events` (`event_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_sc_opponent` FOREIGN KEY (`opponent_id`) REFERENCES `teams` (`team_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_sc_team` FOREIGN KEY (`team_id`) REFERENCES `teams` (`team_id`) ON DELETE CASCADE;

--
-- Constraints for table `students`
--
ALTER TABLE `students`
  ADD CONSTRAINT `students_ibfk_1` FOREIGN KEY (`team_id`) REFERENCES `teams` (`team_id`) ON DELETE SET NULL;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
