-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: May 14, 2025 at 11:30 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `sacco`
--

-- --------------------------------------------------------

--
-- Table structure for table `boosters`
--

CREATE TABLE `boosters` (
  `id` int(11) NOT NULL,
  `member_id` int(11) NOT NULL,
  `date` date NOT NULL,
  `booster_paid` decimal(10,2) NOT NULL DEFAULT 0.00,
  `booster_balance` decimal(10,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `boosters`
--

INSERT INTO `boosters` (`id`, `member_id`, `date`, `booster_paid`, `booster_balance`, `created_at`) VALUES
(2, 6, '2025-05-10', 780.00, 780.00, '2025-05-10 12:36:15'),
(3, 13, '2025-05-10', 87000.00, 87000.00, '2025-05-10 14:42:24'),
(5, 12, '2025-05-11', 25000.00, 25000.00, '2025-05-11 08:09:19'),
(6, 14, '2025-05-11', 8000.00, 8000.00, '2025-05-11 08:23:12'),
(8, 32, '2025-05-11', 17000.00, 17000.00, '2025-05-11 20:23:38'),
(9, 46, '2025-05-12', 70000.00, 70000.00, '2025-05-11 22:34:38'),
(10, 47, '2025-05-12', 400.00, 400.00, '2025-05-12 08:40:31'),
(11, 48, '2025-05-12', 50000.00, 50000.00, '2025-05-12 12:47:51'),
(12, 49, '2025-05-13', 30000.00, 30000.00, '2025-05-13 08:33:50'),
(13, 50, '2025-05-13', 30000.00, 30000.00, '2025-05-13 08:35:52'),
(14, 51, '2025-05-13', 40000.00, 40000.00, '2025-05-13 08:54:31'),
(15, 54, '2025-05-13', 50000.00, 50000.00, '2025-05-13 11:45:06'),
(16, 55, '2025-05-13', 5100.00, 5100.00, '2025-05-13 11:49:11'),
(17, 61, '2025-05-14', 3000.00, 3000.00, '2025-05-13 22:06:46');

-- --------------------------------------------------------

--
-- Table structure for table `groups`
--

CREATE TABLE `groups` (
  `id` int(11) NOT NULL,
  `group_name` varchar(255) NOT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `groups`
--

INSERT INTO `groups` (`id`, `group_name`, `created_by`, `created_at`) VALUES
(1, 'Lion', 8, '2025-05-10 09:36:12'),
(2, 'Girrafe', 1, '2025-05-10 09:55:03'),
(3, 'Samido', 4, '2025-05-10 11:39:59'),
(4, 'Bufallo', 4, '2025-05-10 12:34:54'),
(5, 'Tembo', 4, '2025-05-10 12:50:24'),
(6, 'Rumpage', 4, '2025-05-10 13:42:35'),
(7, 'Gilbert', 5, '2025-05-10 14:02:29'),
(8, 'Africa', 3, '2025-05-10 14:41:02'),
(9, 'Joyce', 6, '2025-05-11 08:21:57'),
(10, 'Chiwawa', 6, '2025-05-11 13:48:10'),
(11, 'Den', 3, '2025-05-11 14:50:59'),
(12, 'Musk', 4, '2025-05-11 15:02:00'),
(13, 'embu', 2, '2025-05-11 16:36:48'),
(14, 'Samia', 2, '2025-05-11 17:26:53'),
(15, 'Amapiano', 8, '2025-05-11 19:34:44'),
(16, 'Wema', 6, '2025-05-11 20:49:25'),
(17, 'Quiver', 7, '2025-05-11 22:33:10'),
(20, 'Wema-2011-Njoro', 4, '2025-05-12 12:40:41'),
(21, 'DownTown-2011', 4, '2025-05-13 08:34:43'),
(22, 'Diamond', 9, '2025-05-13 08:53:25'),
(23, 'Netflix', 6, '2025-05-13 11:42:54'),
(24, 'Youtube', 5, '2025-05-13 22:03:26');

-- --------------------------------------------------------

--
-- Table structure for table `loan_payments`
--

CREATE TABLE `loan_payments` (
  `id` int(11) NOT NULL,
  `loan_id` int(11) NOT NULL,
  `loan_type` varchar(20) NOT NULL,
  `member_id` int(11) NOT NULL,
  `group_id` int(11) NOT NULL,
  `payment_amount` decimal(10,2) NOT NULL,
  `payment_date` date NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `long_term_loan`
--

CREATE TABLE `long_term_loan` (
  `id` int(11) NOT NULL,
  `member_id` int(11) NOT NULL,
  `group_id` int(11) NOT NULL,
  `loan_amount` decimal(10,2) NOT NULL,
  `interest_rate` decimal(5,2) NOT NULL DEFAULT 5.00,
  `payment_time` varchar(50) NOT NULL,
  `current_balance` decimal(10,2) NOT NULL,
  `total_due` decimal(10,2) NOT NULL DEFAULT 0.00,
  `status` enum('active','paid') NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `long_term_loan`
--

INSERT INTO `long_term_loan` (`id`, `member_id`, `group_id`, `loan_amount`, `interest_rate`, `payment_time`, `current_balance`, `total_due`, `status`, `created_at`, `updated_at`) VALUES
(2, 34, 6, 50000.00, 1.50, '2025-05-11', 50000.00, 59000.00, 'active', '2025-05-11 20:29:38', '2025-05-14 09:20:12'),
(3, 45, 9, 80000.00, 1.50, '2025-05-12', 0.00, 81200.00, 'paid', '2025-05-11 21:26:51', '2025-05-13 09:49:41'),
(4, 45, 9, 20000.00, 1.50, '2025-05-12', 0.00, 20300.00, 'paid', '2025-05-11 21:28:24', '2025-05-13 09:49:41'),
(5, 45, 9, 40000.00, 1.50, '2025-05-12', 0.00, 40600.00, 'paid', '2025-05-11 21:44:05', '2025-05-13 09:49:41'),
(6, 47, 1, 1800.00, 1.50, '2025-05-12', 1000.00, 2124.00, 'active', '2025-05-12 09:10:32', '2025-05-14 09:20:12'),
(7, 48, 20, 45000.00, 1.50, '2025-05-12', 15000.00, 53100.00, 'active', '2025-05-12 12:52:28', '2025-05-14 09:20:12'),
(8, 45, 9, 30000.00, 1.50, '2025-05-13', 30450.00, 30450.00, '', '2025-05-13 09:11:53', '2025-05-13 09:11:53'),
(9, 45, 9, 40000.00, 1.50, '2025-05-13', 40600.00, 40600.00, '', '2025-05-13 09:29:39', '2025-05-13 09:29:39'),
(10, 45, 9, 40000.00, 1.50, '2025-05-13', 40600.00, 40600.00, '', '2025-05-13 09:51:40', '2025-05-13 09:51:40'),
(11, 45, 9, 60000.00, 1.50, '12 months', 0.00, 60900.00, 'paid', '2025-05-13 10:09:48', '2025-05-13 10:11:45'),
(12, 53, 9, 45000.00, 1.50, '12 months', 45000.00, 53100.00, 'active', '2025-05-13 10:26:40', '2025-05-14 09:20:12'),
(13, 56, 23, 30000.00, 1.50, '12 months', 30000.00, 35400.00, 'active', '2025-05-13 11:55:51', '2025-05-14 09:20:12'),
(14, 57, 23, 60000.00, 1.50, '12 months', 60000.00, 0.00, 'paid', '2025-05-13 11:59:45', '2025-05-14 09:19:24'),
(15, 61, 24, 30000.00, 1.50, '12 months', 30000.00, 35400.00, 'active', '2025-05-13 22:08:37', '2025-05-14 09:20:12'),
(16, 66, 10, 40000.00, 1.50, '12 months', 40000.00, 47200.00, 'active', '2025-05-14 09:24:37', '2025-05-14 09:24:37');

-- --------------------------------------------------------

--
-- Table structure for table `long_term_loan_payments`
--

CREATE TABLE `long_term_loan_payments` (
  `id` int(11) NOT NULL,
  `loan_id` int(11) NOT NULL,
  `member_id` int(11) NOT NULL,
  `group_id` int(11) NOT NULL,
  `payment_amount` decimal(10,2) NOT NULL,
  `payment_date` date NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `long_term_loan_payments`
--

INSERT INTO `long_term_loan_payments` (`id`, `loan_id`, `member_id`, `group_id`, `payment_amount`, `payment_date`, `created_at`) VALUES
(1, 5, 45, 9, 15000.00, '2025-05-12', '2025-05-11 21:44:52'),
(2, 6, 47, 1, 800.00, '2025-05-12', '2025-05-12 09:15:57'),
(3, 7, 48, 20, 30000.00, '2025-05-12', '2025-05-12 12:57:27'),
(4, 11, 45, 9, 40000.00, '2025-05-13', '2025-05-13 10:10:29'),
(5, 11, 45, 9, 20000.00, '2025-05-13', '2025-05-13 10:11:45'),
(6, 12, 53, 9, 30000.00, '2025-05-13', '2025-05-13 11:09:56'),
(7, 12, 53, 9, 3000.00, '2025-05-13', '2025-05-13 11:15:56'),
(8, 14, 57, 23, 60000.00, '2025-05-13', '2025-05-13 12:00:10'),
(9, 14, 57, 23, 900.00, '2025-05-14', '2025-05-14 09:19:24');

-- --------------------------------------------------------

--
-- Table structure for table `members`
--

CREATE TABLE `members` (
  `id` int(11) NOT NULL,
  `group_id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `id_no` varchar(20) NOT NULL,
  `contact` varchar(15) NOT NULL,
  `next_of_kin` varchar(255) NOT NULL,
  `reg_fee` decimal(10,2) NOT NULL,
  `book_fee` decimal(10,2) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `members`
--

INSERT INTO `members` (`id`, `group_id`, `name`, `id_no`, `contact`, `next_of_kin`, `reg_fee`, `book_fee`, `created_at`) VALUES
(2, 2, 'Tugun', 'Sarif', '45678', 'ertyu', 5678.00, 34567.00, '2025-05-10 09:55:30'),
(3, 2, 'Samia', '1234567', '078654232', 'Uhuru', 600.00, 800.00, '2025-05-10 09:57:11'),
(4, 2, 'Masaka Robert Simion', '809765434', '0748499038', 'Yugon', 780.00, 900.00, '2025-05-10 09:59:48'),
(6, 4, 'Gimmie', '6785432', '0757195345', 'yugo', 800.00, 900.00, '2025-05-10 12:35:22'),
(7, 5, 'Rampage', '6789012', '0757195345', 'Robert', 900.00, 900.00, '2025-05-10 12:50:57'),
(8, 5, 'Susan', '678321445', '076543212', 'Huncho', 900.00, 900.00, '2025-05-10 12:58:22'),
(9, 4, 'Robert', '308765430', '0112225426', 'Masaka', 900.00, 900.00, '2025-05-10 13:35:13'),
(10, 4, 'Masaka Robert Simion', '56789032', '0745321956', 'Roberto', 907.00, 907.00, '2025-05-10 13:41:44'),
(11, 6, 'Tito', '12345213', '0798765443', 'Gun', 7800.00, 7800.00, '2025-05-10 13:43:03'),
(12, 7, 'Gilbert', '567890123', '0768564321', 'Gil', 876.00, 678.00, '2025-05-10 14:03:01'),
(13, 8, 'Dantez', '65432789', '0765432167', '976543', 78690.00, 9087545.00, '2025-05-10 14:41:37'),
(14, 9, 'Tito', '35667899', '0976553920', 'Kilgermoon', 8900.00, 9000.00, '2025-05-11 08:22:29'),
(15, 3, 'sharon musyoki', '76789090', '0757195345', 'Kamanthe', 900.00, 900.00, '2025-05-11 12:58:01'),
(16, 9, 'Sammie', '1234523142', '906567456', 'Uhuru', 890.00, 890.00, '2025-05-11 13:24:02'),
(17, 9, 'Samson', '89754312', '078643312', 'Daniel', 9000.00, 8000.00, '2025-05-11 13:48:56'),
(18, 9, 'Masaka', '789008765', '0757195345', 'Robert', 9000.00, 9000.00, '2025-05-11 14:07:42'),
(19, 10, 'Samsonie', '234567345', '0112225426', 'Daniel', 890.00, 890.00, '2025-05-11 14:09:11'),
(20, 10, 'Getrudee', '123454321', '0757195343', 'Shemeji', 900.00, 900.00, '2025-05-11 14:28:46'),
(21, 9, 'Otieno', '3423156743', '0765428967', 'Urus Lambo', 890.00, 900.00, '2025-05-11 14:38:15'),
(22, 10, 'Okamba', '7654890543', '0754389041', 'Godness', 200.00, 300.00, '2025-05-11 14:39:39'),
(23, 11, 'Rozzie', '4567897654', '0786543123', 'Mercy', 8900.00, 9000.00, '2025-05-11 14:51:42'),
(25, 12, 'Honey', '4567198642', '0765438990', 'Bee', 6700.00, 7800.00, '2025-05-11 15:13:26'),
(26, 13, 'Tina', '7896532156', '0797654321', 'Wambui', 3000.00, 8000.00, '2025-05-11 16:37:28'),
(27, 14, 'Ronie', '4563214567', '0786542891', 'Suluhu', 1000.00, 1000.00, '2025-05-11 17:27:28'),
(28, 10, 'Kilger', '7890654312', '0789654321', 'Robert', 900.00, 900.00, '2025-05-11 19:30:02'),
(29, 9, 'Tazan', '7685438901', '0789658903', 'kenya', 900.00, 1000.00, '2025-05-11 19:31:14'),
(30, 15, 'Mapoza', '7571953450', '0757195445', 'Mix', 1000.00, 1000.00, '2025-05-11 19:35:22'),
(31, 9, 'Samido', '9879076541', '0757195643', 'Jamila', 890.00, 900.00, '2025-05-11 20:00:02'),
(32, 8, 'Ruto', '7890654132', '0789654789', 'Gachagua', 10000.00, 5000.00, '2025-05-11 20:23:03'),
(33, 11, 'Suluhu', '1234567854', '0789654316', 'Hassan', 12000.00, 13900.00, '2025-05-11 20:25:44'),
(34, 6, 'karua', '1234564567', '0112225436', 'wamalwa', 9000.00, 9000.00, '2025-05-11 20:28:29'),
(35, 16, 'Dogo', '40210841', '0789654189', 'suzan', 2000.00, 3000.00, '2025-05-11 20:50:27'),
(36, 16, 'Dinial', '456790767', '0768543218', 'Humble', 2000.00, 3000.00, '2025-05-11 20:53:48'),
(37, 16, 'Mum', '0914326789', '0742189065', 'Dad', 20000.00, 30000.00, '2025-05-11 20:58:33'),
(38, 16, 'Sister', '8976512458', '0786547719', 'Brother', 2000.00, 3000.00, '2025-05-11 21:05:34'),
(40, 15, 'Funtom', '1244445678', '0767890098', 'Thomas', 678.00, 9800.00, '2025-05-11 21:09:34'),
(41, 16, 'Sonie', '9876534556', '0766654231', 'Mulamwa', 3000.00, 3500.00, '2025-05-11 21:10:47'),
(42, 15, 'Kimie', '9987776542', '0788899654', 'Kimani', 3000.00, 3000.00, '2025-05-11 21:11:52'),
(43, 16, 'Goodness', '7888965431', '0765534527', 'Hunchin', 3000.00, 2000.00, '2025-05-11 21:12:45'),
(44, 16, 'Men', '8999776654', '0786543332', 'Women', 890.00, 900.00, '2025-05-10 21:00:00'),
(45, 9, 'Enginerr sudi', '9877766522', '0766655541', 'Computer scientist', 9000.00, 9000.00, '2025-01-10 21:00:00'),
(46, 17, 'Emanuel', '78965431', '0788965443', 'Joseph', 89000.00, 9000.00, '2025-05-11 21:00:00'),
(47, 1, 'Joyce', '23267522', '0724692863', 'Jane Kamau', 200.00, 200.00, '2025-01-11 21:00:00'),
(48, 20, 'Dantez', '45678932', '0757888654', 'None', 200.00, 200.00, '2025-01-11 21:00:00'),
(49, 4, 'Ndumakwili', '21345673', '0789654321', 'Hunny', 3000.00, 3500.00, '2025-05-12 21:00:00'),
(50, 21, 'Sammielie', '21567843', '0765554328', 'Emanuela', 2000.00, 2000.00, '2025-05-12 21:00:00'),
(51, 22, 'Alikiba', '54678903', '0766543289', 'Mondi', 300.00, 300.00, '2025-05-12 21:00:00'),
(52, 10, 'Pone', '21346789', '0768908763', 'Xineo', 200.00, 200.00, '2025-05-12 21:00:00'),
(53, 9, 'Jalas', '23455543', '0789655543', 'Owino', 250.00, 250.00, '2025-01-12 21:00:00'),
(54, 23, 'Rambo', '3456783128', '0113456732', 'Kanambo', 200.00, 200.00, '2025-05-12 21:00:00'),
(55, 23, 'Salimani', '65453678', '0112456723', 'Yugo', 390.00, 200.00, '2025-01-12 21:00:00'),
(56, 23, 'Zamzam', '5466738910', '0765433345', 'Zamia', 2000.00, 2000.00, '2025-01-06 21:00:00'),
(57, 23, 'Uhuru Mwigai', '87655467', '0765435672', 'None', 30000.00, 20000.00, '2025-01-12 21:00:00'),
(58, 7, 'Queen sharon', '45678909', '0748499038', 'mother', 130000.00, 30000.00, '2003-12-03 21:00:00'),
(59, 7, 'Sudi', '21456743', '0765432134', 'none', 800.00, 800.00, '2025-01-12 21:00:00'),
(60, 7, 'Amoni', '21334567', '0789998643', 'none', 200.00, 200.00, '2025-01-06 21:00:00'),
(61, 24, 'Safaricom', '25463789', '0766546389', 'Link', 3000.00, 3000.00, '2025-01-06 21:00:00'),
(62, 24, 'Tugi', '29003764', '0766687932', 'Munich', 400.00, 300.00, '2025-01-06 21:00:00'),
(63, 24, 'Elias', '21345678', '0767554322', 'Yuige', 300.00, 300.00, '2025-01-06 21:00:00'),
(64, 24, 'Mtungi', '2344451768', '0788645324', 'Urus', 200.00, 200.00, '2025-01-06 21:00:00'),
(65, 10, 'Sacco', '2344516789', '0788654123', 'Wema', 200.00, 200.00, '2025-05-13 21:00:00'),
(66, 10, 'Rashidie', '23145678', '0766534526', 'Omarie', 200.00, 200.00, '2025-01-06 21:00:00');

-- --------------------------------------------------------

--
-- Table structure for table `projects`
--

CREATE TABLE `projects` (
  `id` int(11) NOT NULL,
  `member_id` int(11) NOT NULL,
  `group_id` int(11) NOT NULL,
  `project_name` varchar(255) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `assigned_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `projects`
--

INSERT INTO `projects` (`id`, `member_id`, `group_id`, `project_name`, `amount`, `assigned_by`, `created_at`) VALUES
(3, 10, 4, 'Rentals', 60000.00, 4, '2025-05-11 09:06:30'),
(4, 7, 5, 'Building A Lake', 700000.00, 4, '2025-05-11 09:07:08'),
(5, 14, 9, 'School Fees', 90000.00, 6, '2025-05-11 10:06:12'),
(6, 14, 9, 'School Fees', 90000.00, 6, '2025-05-11 10:14:33'),
(7, 14, 9, 'School Fees', 95000.00, 6, '2025-05-11 10:15:33'),
(8, 22, 10, 'School Fees', 90000.00, 6, '2025-05-11 21:59:44'),
(10, 47, 1, 'Building a tank', 35000.00, 8, '2025-05-12 09:41:14'),
(11, 48, 20, 'Building a tank', 40000.00, 9, '2025-05-12 12:58:13'),
(12, 61, 24, 'Home', 45000.00, 5, '2025-05-13 22:09:17');

-- --------------------------------------------------------

--
-- Table structure for table `savings_paid`
--

CREATE TABLE `savings_paid` (
  `id` int(11) NOT NULL,
  `member_id` int(11) NOT NULL,
  `date` date NOT NULL,
  `savings_paid` decimal(10,2) NOT NULL DEFAULT 0.00,
  `withdrawal_fines` decimal(10,2) NOT NULL DEFAULT 0.00,
  `savings_balance` decimal(10,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `savings_paid`
--

INSERT INTO `savings_paid` (`id`, `member_id`, `date`, `savings_paid`, `withdrawal_fines`, `savings_balance`, `created_at`) VALUES
(2, 2, '2025-05-10', 40000.00, 2000.00, 38000.00, '2025-05-10 09:58:28'),
(3, 3, '2025-05-10', 400000.00, 200000.00, 200000.00, '2025-05-10 10:00:56'),
(5, 6, '2025-05-10', 40000.00, 3000.00, 37000.00, '2025-05-10 12:35:59'),
(6, 7, '2025-05-10', 30000.00, 12000.00, 18000.00, '2025-05-10 12:51:39'),
(7, 12, '2025-05-10', 90000.00, 1000.00, 89000.00, '2025-05-10 14:04:01'),
(8, 12, '2025-05-10', 10000.00, 5000.00, 94000.00, '2025-05-10 14:04:27'),
(9, 13, '2025-05-10', 700000.00, 0.00, 700000.00, '2025-05-10 14:42:02'),
(10, 12, '2025-05-11', 58000.00, 7000.00, 145000.00, '2025-05-11 08:10:34'),
(11, 14, '2025-05-11', 70900.00, 5000.00, 65900.00, '2025-05-11 08:22:56'),
(12, 26, '2025-05-11', 8900.00, 1900.00, 8000.00, '2025-05-11 16:37:46'),
(13, 30, '2025-05-11', 20000.00, 1000.00, 19000.00, '2025-05-11 19:35:45'),
(14, 45, '2025-05-11', 80000.00, 10000.00, 70000.00, '2025-05-11 21:43:30'),
(15, 46, '2025-05-12', 70000.00, 20000.00, 50000.00, '2025-05-11 22:34:14'),
(16, 47, '2025-05-12', 600.00, 0.00, 600.00, '2025-05-12 08:39:54'),
(17, 48, '2025-05-12', 25000.00, 5000.00, 15000.00, '2025-05-12 12:51:12'),
(18, 53, '2025-05-13', 30000.00, 3500.00, 26500.00, '2025-05-13 10:26:14'),
(19, 54, '2025-05-13', 200000.00, 30000.00, 170000.00, '2025-05-13 11:44:40'),
(20, 55, '2025-05-13', 20000.00, 3000.00, 0.00, '2025-05-13 11:48:42'),
(21, 56, '2025-05-13', 20000.00, 5000.00, 15000.00, '2025-05-13 11:55:17'),
(22, 57, '2025-05-13', 100000.00, 5000.00, 95000.00, '2025-05-13 11:58:24'),
(23, 59, '2025-05-13', 50000.00, 2900.00, 47100.00, '2025-05-13 12:27:37'),
(24, 60, '2025-05-13', 90000.00, 0.00, 90000.00, '2025-05-13 12:29:49'),
(25, 61, '2025-05-14', 30000.00, 2000.00, 28000.00, '2025-05-13 22:08:10'),
(26, 66, '2025-05-14', 30000.00, 0.00, 30000.00, '2025-05-14 09:23:48');

-- --------------------------------------------------------

--
-- Table structure for table `short_term_loan`
--

CREATE TABLE `short_term_loan` (
  `id` int(11) NOT NULL,
  `member_id` int(11) NOT NULL,
  `group_id` int(11) NOT NULL,
  `loan_amount` decimal(10,2) NOT NULL,
  `interest_rate` decimal(5,2) NOT NULL DEFAULT 10.00,
  `payment_time` varchar(50) NOT NULL,
  `current_balance` decimal(10,2) NOT NULL,
  `status` enum('active','paid') NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `short_term_loan`
--

INSERT INTO `short_term_loan` (`id`, `member_id`, `group_id`, `loan_amount`, `interest_rate`, `payment_time`, `current_balance`, `status`, `created_at`, `updated_at`) VALUES
(2, 3, 2, 780000.00, 10.00, '2025-05-10', 780000.00, 'active', '2025-05-10 10:02:01', '2025-05-10 10:02:01'),
(4, 6, 4, 7000.00, 10.00, '2025-05-10', 0.00, 'paid', '2025-05-10 12:36:46', '2025-05-11 17:09:14'),
(5, 12, 7, 7000.00, 10.00, '2025-05-10', 2000.00, 'active', '2025-05-10 14:11:50', '2025-05-11 08:08:56'),
(6, 13, 8, 79000.00, 10.00, '2025-05-10', 0.00, 'paid', '2025-05-10 14:42:39', '2025-05-11 17:09:14'),
(7, 13, 8, 105000.00, 10.00, '2025-05-10', 0.00, 'paid', '2025-05-10 15:01:33', '2025-05-11 17:09:14'),
(9, 14, 9, 700000.00, 10.00, '2025-05-11', 0.00, 'paid', '2025-05-11 08:23:28', '2025-05-11 17:09:14'),
(10, 14, 9, 60000.00, 10.00, '2025-05-11', 0.00, 'paid', '2025-05-11 09:52:16', '2025-05-11 17:09:14'),
(11, 14, 9, 70000.00, 10.00, '2025-05-11', 0.00, 'paid', '2025-05-11 10:01:01', '2025-05-11 21:02:27'),
(14, 25, 12, 50000.00, 10.00, '2025-05-11', 25000.00, 'active', '2025-05-11 15:46:49', '2025-05-11 15:57:43'),
(15, 13, 8, 70000.00, 10.00, '2025-05-11', 0.00, 'paid', '2025-05-11 17:11:55', '2025-05-11 17:17:21'),
(16, 29, 9, 9000.00, 10.00, '2025-05-11', 0.00, 'paid', '2025-05-11 19:31:55', '2025-05-11 19:32:35'),
(17, 30, 15, 30000.00, 10.00, '2025-06-11', 0.00, 'paid', '2025-05-11 19:36:44', '2025-05-11 21:02:49'),
(18, 46, 17, 30000.00, 10.00, '2025-05-12', 15445.00, 'active', '2025-05-11 22:35:00', '2025-05-11 22:35:54'),
(19, 47, 1, 5000.00, 10.00, '2025-05-12', 0.00, 'paid', '2025-05-12 09:03:58', '2025-05-12 09:09:30'),
(20, 48, 20, 13500.00, 10.00, '2025-05-12', 0.00, 'paid', '2025-05-12 12:48:47', '2025-05-12 12:56:53'),
(21, 49, 4, 30400.00, 10.00, '2025-05-13', 30400.00, 'active', '2025-05-13 08:34:22', '2025-05-13 08:34:22'),
(22, 50, 21, 32000.00, 10.00, '2025-05-13', 32000.00, 'active', '2025-05-13 08:36:57', '2025-05-13 08:36:57'),
(23, 51, 22, 40000.00, 10.00, '2025-05-13', 40000.00, 'active', '2025-05-13 08:54:51', '2025-05-13 08:54:51'),
(24, 20, 10, 30000.00, 10.00, '2025-05-13', 15000.00, 'active', '2025-05-13 10:19:36', '2025-05-13 10:20:05'),
(25, 54, 23, 40000.00, 10.00, '2025-05-13', 10000.00, 'active', '2025-05-13 11:45:36', '2025-05-13 11:46:31'),
(26, 61, 24, 40000.00, 10.00, '2025-05-14', 40000.00, 'active', '2025-05-13 22:07:15', '2025-05-13 22:07:15');

-- --------------------------------------------------------

--
-- Table structure for table `short_term_loan_payments`
--

CREATE TABLE `short_term_loan_payments` (
  `id` int(11) NOT NULL,
  `loan_id` int(11) NOT NULL,
  `member_id` int(11) NOT NULL,
  `group_id` int(11) NOT NULL,
  `payment_amount` decimal(10,2) NOT NULL,
  `payment_date` date NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `short_term_loan_payments`
--

INSERT INTO `short_term_loan_payments` (`id`, `loan_id`, `member_id`, `group_id`, `payment_amount`, `payment_date`, `created_at`) VALUES
(1, 6, 13, 8, 79000.00, '2025-05-10', '2025-05-10 15:00:55'),
(2, 7, 13, 8, 80000.00, '2025-05-10', '2025-05-10 15:02:09'),
(6, 5, 12, 7, 5000.00, '2025-05-11', '2025-05-11 08:08:56'),
(7, 9, 14, 9, 650000.00, '2025-05-11', '2025-05-11 08:23:59'),
(8, 10, 14, 9, 60000.00, '2025-05-11', '2025-05-11 10:00:24'),
(9, 14, 25, 12, 25000.00, '2025-05-11', '2025-05-11 15:57:43'),
(10, 7, 13, 8, 25000.00, '2025-05-11', '2025-05-11 17:02:22'),
(11, 15, 13, 8, 70000.00, '2025-05-11', '2025-05-11 17:17:21'),
(12, 16, 29, 9, 9000.00, '2025-05-11', '2025-05-11 19:32:35'),
(13, 17, 30, 15, 18000.00, '2025-05-11', '2025-05-11 19:37:41'),
(14, 17, 30, 15, 8000.00, '2025-05-11', '2025-05-11 19:38:30'),
(15, 17, 30, 15, 1500.00, '2025-05-11', '2025-05-11 20:19:02'),
(16, 18, 46, 17, 14555.00, '2025-05-12', '2025-05-11 22:35:54'),
(17, 19, 47, 1, 2500.00, '2025-05-12', '2025-05-12 09:05:47'),
(18, 19, 47, 1, 500.00, '2025-05-12', '2025-05-12 09:08:35'),
(19, 20, 48, 20, 3000.00, '2025-05-12', '2025-05-12 12:50:11'),
(20, 20, 48, 20, 10500.00, '2025-05-12', '2025-05-12 12:56:53'),
(21, 24, 20, 10, 15000.00, '2025-05-13', '2025-05-13 10:20:05'),
(22, 25, 54, 23, 30000.00, '2025-05-13', '2025-05-13 11:46:31');

-- --------------------------------------------------------

--
-- Table structure for table `system_settings`
--

CREATE TABLE `system_settings` (
  `id` int(11) NOT NULL,
  `setting_name` varchar(100) NOT NULL,
  `setting_value` text NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `updated_by` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `system_settings`
--

INSERT INTO `system_settings` (`id`, `setting_name`, `setting_value`, `updated_at`, `updated_by`) VALUES
(1, 'short_term_loan_interest_rate', '10', '2025-05-11 21:27:43', 1),
(2, 'long_term_loan_interest_rate', '1.5', '2025-05-11 21:27:43', 1),
(6, 'long_term_max_loan_multiplier', '3', '2025-05-11 21:27:43', 1);

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `full_name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `password` varchar(255) NOT NULL,
  `profile_picture` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `registration_date` datetime DEFAULT current_timestamp(),
  `role` enum('admin','user') NOT NULL DEFAULT 'user'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `full_name`, `email`, `password`, `profile_picture`, `created_at`, `registration_date`, `role`) VALUES
(1, 'Kilgermoontez', 'masakarobert966@gmail.com', '$2y$10$BOwTJuCyXdMmovC1zf9kVOEW9mL8LThhQDNp0H9QInScLMyEro3Xu', 'uploads/1_1746870053.png', '2025-05-10 09:35:52', '2025-05-10 12:54:00', 'admin'),
(2, 'Sharon', 'sharoon@gmail.com', '$2y$10$nyhKcOaxwSEOPsqEwCjXF.GU/1ZFtIaAQoqWwTMR4LmyIfDAVBiJ6', 'uploads/2_1746877053.png', '2025-05-10 11:25:24', '2025-05-10 14:25:24', 'user'),
(3, 'Kamanthe', 'sharoonie@gmail.com', '$2y$10$OxSCEb3l2UtCZ.dRC1phGe9vPnbNQbNc.AZ6wW53EG0m9viI2NViO', 'uploads/3_1746876471.png', '2025-05-10 11:27:15', '2025-05-10 14:27:15', 'user'),
(4, 'Stevo', 'steve@gmail.com', '$2y$10$uTkkxEu4LyCFy2vTRuwNke5qR42oxuUJUtFewskbdU0pSf7p14y5y', 'uploads/4_1746884039.png', '2025-05-10 12:33:11', '2025-05-10 15:33:11', 'user'),
(5, 'Gilbert', 'gilbert@gmail.com', '$2y$10$U0Tf0Hrv1kBsOumWH3Z2DeExUj94BkaocC6KzFrbhHI1ELantrGVy', 'uploads/5_1747126329.png', '2025-05-10 14:01:51', '2025-05-10 17:01:51', 'user'),
(6, 'Huncho', 'joyceernest54@gmail.com', '$2y$10$vR98LydAKhvNw7ebLd9OCeZQxMeKR1ONnSLc5/Hhj2uauBayET.Ou', 'uploads/6_1746951701.png', '2025-05-11 08:21:03', '2025-05-11 11:21:03', 'user'),
(7, 'Robert', 'robertmasaka600@gmail.com', '$2y$10$Ns0IO8nJCaM1NQ8jiG0Z7uffUMQSVlGMQhQqU7fiiHRzR0yqae8T6', 'uploads/7_1747002985.png', '2025-05-11 22:32:33', '2025-05-12 01:32:33', 'user'),
(8, 'Getrude', 'lion@gmail.com', '$2y$10$G9WkukxVgrIbgvI.xdLIBur95WS1XNV3/w3K3VrHvCuyk47Kkqdx2', 'uploads/8_1747041466.png', '2025-05-12 08:32:32', '2025-05-12 11:32:32', 'user'),
(9, 'Suzan Tabie', 'Wema@gmail.com', '$2y$10$i2Z1vNNO0TSjNHNLjWpC8ONxPIzz.9KPSYYYZ3vdIUZA2kCapnktm', 'uploads/9_1747054727.png', '2025-05-12 12:38:14', '2025-05-12 15:38:14', 'user');

-- --------------------------------------------------------

--
-- Table structure for table `user_activities`
--

CREATE TABLE `user_activities` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `action` varchar(50) NOT NULL,
  `description` text DEFAULT NULL,
  `member_id` int(11) DEFAULT NULL,
  `timestamp` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `user_activities`
--

INSERT INTO `user_activities` (`id`, `user_id`, `action`, `description`, `member_id`, `timestamp`) VALUES
(1, 1, 'update_settings', 'Updated system settings', NULL, '2025-05-10 15:31:20'),
(2, 1, 'logout', 'User logged out', NULL, '2025-05-10 15:31:44'),
(3, 2, 'login', 'User logged in with email: sharoon@gmail.com', NULL, '2025-05-10 15:31:50'),
(4, 2, 'logout', 'User logged out', NULL, '2025-05-10 15:32:25'),
(5, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-10 15:32:31'),
(6, 1, 'logout', 'User logged out', NULL, '2025-05-10 15:33:56'),
(7, 4, 'login', 'User logged in with email: steve@gmail.com', NULL, '2025-05-10 15:34:16'),
(8, 4, 'logout', 'User logged out', NULL, '2025-05-10 15:36:51'),
(9, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-10 15:36:59'),
(10, 1, 'logout', 'Admin logged out', NULL, '2025-05-10 15:47:51'),
(11, 2, 'login', 'User logged in with email: sharoon@gmail.com', NULL, '2025-05-10 15:48:12'),
(12, 2, 'logout', 'User logged out', NULL, '2025-05-10 15:48:49'),
(13, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-10 15:49:02'),
(14, 1, 'logout', 'User logged out', NULL, '2025-05-10 15:49:41'),
(15, 4, 'login', 'User logged in with email: steve@gmail.com', NULL, '2025-05-10 15:49:55'),
(16, 4, 'logout', 'User logged out', NULL, '2025-05-10 15:59:19'),
(17, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-10 15:59:31'),
(18, 1, 'logout', 'Admin logged out', NULL, '2025-05-10 16:00:19'),
(19, 4, 'login', 'User logged in with email: steve@gmail.com', NULL, '2025-05-10 16:00:28'),
(20, 4, 'logout', 'User logged out', NULL, '2025-05-10 16:50:52'),
(21, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-10 16:50:58'),
(22, 1, 'logout', 'User logged out', NULL, '2025-05-10 17:01:56'),
(23, 5, 'login', 'User logged in with email: gilbert@gmail.com', NULL, '2025-05-10 17:02:13'),
(24, 5, 'assign_loan', 'Assigned short-term loan of 7,000.00 to member ID 12', 12, '2025-05-10 17:11:50'),
(25, 5, 'logout', 'User logged out', NULL, '2025-05-10 17:15:57'),
(26, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-10 17:16:00'),
(27, 1, 'logout', 'Admin logged out', NULL, '2025-05-10 17:17:08'),
(28, 4, 'login', 'User logged in with email: steve@gmail.com', NULL, '2025-05-10 17:17:17'),
(29, 4, 'logout', 'User logged out', NULL, '2025-05-10 17:17:55'),
(30, 4, 'login', 'User logged in with email: steve@gmail.com', NULL, '2025-05-10 17:23:47'),
(31, 4, 'logout', 'User logged out', NULL, '2025-05-10 17:23:54'),
(32, 4, 'login', 'User logged in with email: steve@gmail.com', NULL, '2025-05-10 17:31:37'),
(33, 4, 'logout', 'User logged out', NULL, '2025-05-10 17:31:42'),
(34, 4, 'login', 'User logged in with email: steve@gmail.com', NULL, '2025-05-10 17:38:58'),
(35, 4, 'logout', 'User logged out', NULL, '2025-05-10 17:39:20'),
(36, 2, 'login', 'User logged in with email: sharoon@gmail.com', NULL, '2025-05-10 17:39:26'),
(37, 2, 'logout', 'User logged out', NULL, '2025-05-10 17:39:37'),
(38, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-10 17:39:49'),
(39, 1, 'logout', 'User logged out', NULL, '2025-05-10 17:40:18'),
(40, 3, 'login', 'User logged in with email: sharoonie@gmail.com', NULL, '2025-05-10 17:40:46'),
(41, 3, 'add_booster', 'Added booster of 87,000.00 for member ID 13', 13, '2025-05-10 17:42:24'),
(42, 3, 'assign_loan', 'Assigned short-term loan of 79,000.00 to member ID 13', 13, '2025-05-10 17:42:39'),
(43, 3, 'assign_loan', 'Assigned short-term loan of 105,000.00 to member ID 13', 13, '2025-05-10 18:01:33'),
(44, 3, 'logout', 'User logged out', NULL, '2025-05-10 18:02:20'),
(45, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-10 18:02:23'),
(46, 1, 'logout', 'Admin logged out', NULL, '2025-05-10 18:24:21'),
(47, 2, 'login', 'User logged in with email: sharoon@gmail.com', NULL, '2025-05-10 18:24:41'),
(48, 2, 'assign_loan', 'Assigned short-term loan of 50,000.00 to member ID 5', NULL, '2025-05-10 18:26:35'),
(49, 2, 'logout', 'User logged out', NULL, '2025-05-10 18:26:41'),
(50, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-10 18:26:50'),
(51, 1, 'logout', 'Admin logged out', NULL, '2025-05-10 18:27:22'),
(52, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-10 19:30:37'),
(53, 1, 'logout', 'Admin logged out', NULL, '2025-05-10 19:31:02'),
(54, 2, 'login', 'User logged in with email: sharoon@gmail.com', NULL, '2025-05-10 19:31:13'),
(55, 2, 'add_booster', 'Added booster of 57,000.00 for member ID 5', NULL, '2025-05-10 19:31:44'),
(56, 2, 'logout', 'User logged out', NULL, '2025-05-10 19:32:32'),
(57, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-10 19:32:37'),
(58, 1, 'logout', 'Admin logged out', NULL, '2025-05-10 19:33:42'),
(59, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-10 23:07:15'),
(60, 1, 'logout', 'Admin logged out', NULL, '2025-05-10 23:32:36'),
(61, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-10 23:32:40'),
(62, 1, 'logout', 'Admin logged out', NULL, '2025-05-10 23:32:49'),
(63, 2, 'login', 'User logged in with email: sharoon@gmail.com', NULL, '2025-05-10 23:32:55'),
(64, 2, 'logout', 'User logged out', NULL, '2025-05-10 23:33:23'),
(65, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-10 23:33:29'),
(66, 2, 'login', 'User logged in with email: sharoon@gmail.com', NULL, '2025-05-10 23:43:13'),
(67, 2, 'logout', 'User logged out', NULL, '2025-05-10 23:44:15'),
(68, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-10 23:44:22'),
(69, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-11 10:35:30'),
(70, 1, 'logout', 'User logged out', NULL, '2025-05-11 11:07:39'),
(71, 5, 'login', 'User logged in with email: gilbert@gmail.com', NULL, '2025-05-11 11:08:02'),
(72, 5, 'add_booster', 'Added booster of 25,000.00 for member ID 12', 12, '2025-05-11 11:09:19'),
(73, 5, 'logout', 'User logged out', NULL, '2025-05-11 11:10:44'),
(74, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-11 11:10:54'),
(75, 6, 'signup', 'User signed up with email: joyceernest54@gmail.com', NULL, '2025-05-11 11:21:03'),
(76, 6, 'login', 'User logged in with email: joyceernest54@gmail.com', NULL, '2025-05-11 11:21:12'),
(77, 6, 'add_booster', 'Added booster of 80,000.00 for member ID 14', 14, '2025-05-11 11:23:12'),
(78, 6, 'assign_loan', 'Assigned short-term loan of 700,000.00 to member ID 14', 14, '2025-05-11 11:23:28'),
(79, 6, 'logout', 'User logged out', NULL, '2025-05-11 11:24:06'),
(80, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-11 11:24:14'),
(81, 2, 'login', 'User logged in with email: sharoon@gmail.com', NULL, '2025-05-11 11:38:13'),
(82, 2, 'logout', 'User logged out', NULL, '2025-05-11 11:50:04'),
(83, 6, 'login', 'User logged in with email: joyceernest54@gmail.com', NULL, '2025-05-11 11:50:16'),
(84, 6, 'logout', 'User logged out', NULL, '2025-05-11 11:55:54'),
(85, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-11 11:56:01'),
(86, 1, 'logout', 'Admin logged out', NULL, '2025-05-11 12:05:31'),
(87, 4, 'login', 'User logged in with email: steve@gmail.com', NULL, '2025-05-11 12:05:49'),
(88, 4, 'logout', 'User logged out', NULL, '2025-05-11 12:07:18'),
(89, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-11 12:07:26'),
(90, 1, 'logout', 'User logged out', NULL, '2025-05-11 12:16:22'),
(91, 6, 'login', 'User logged in with email: joyceernest54@gmail.com', NULL, '2025-05-11 12:16:30'),
(92, 6, 'logout', 'User logged out', NULL, '2025-05-11 12:17:07'),
(93, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-11 12:17:16'),
(94, 1, 'logout', 'User logged out', NULL, '2025-05-11 12:23:01'),
(95, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-11 12:23:15'),
(96, 6, 'login', 'User logged in with email: joyceernest54@gmail.com', NULL, '2025-05-11 12:33:21'),
(97, 6, 'update_booster', 'Updated booster record ID 6 for member ID 14', 14, '2025-05-11 12:39:02'),
(98, 6, 'add_booster', 'Added booster of 11,000.00 for member ID 14', 14, '2025-05-11 12:39:18'),
(99, 6, 'delete_booster', 'Deleted booster record ID 7 for member ID 14', 14, '2025-05-11 12:39:38'),
(100, 6, 'remove_loan', 'Removed short-term loan ID 9 for member ID 14', 14, '2025-05-11 12:52:03'),
(101, 6, 'assign_loan', 'Assigned short-term loan of 60,000.00 to member ID 14', 14, '2025-05-11 12:52:16'),
(102, 6, 'assign_loan', 'Assigned short-term loan of 70,000.00 to member ID 14', 14, '2025-05-11 13:01:01'),
(103, 6, 'assign_project', 'Assigned project \'School Fees\' with amount 90,000.00 to member ID 14', 14, '2025-05-11 13:14:33'),
(104, 6, 'assign_project', 'Assigned project \'School Fees\' with amount 90,000.00 to member ID 14', 14, '2025-05-11 13:15:33'),
(105, 6, 'update_project', 'Updated project ID 7 to \'School Fees\' with amount 95,000.00 for member ID 14', 14, '2025-05-11 13:15:52'),
(106, 6, 'logout', 'User logged out', NULL, '2025-05-11 13:16:05'),
(107, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-11 13:16:12'),
(108, 2, 'logout', 'User logged out', NULL, '2025-05-11 16:09:05'),
(109, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-11 16:09:12'),
(110, 1, 'logout', 'User logged out', NULL, '2025-05-11 16:14:52'),
(111, 6, 'login', 'User logged in with email: joyceernest54@gmail.com', NULL, '2025-05-11 16:14:58'),
(112, 6, 'logout', 'User logged out', NULL, '2025-05-11 16:28:06'),
(113, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-11 16:28:14'),
(114, 1, 'logout', 'User logged out', NULL, '2025-05-11 16:34:32'),
(115, 6, 'login', 'User logged in with email: joyceernest54@gmail.com', NULL, '2025-05-11 16:34:37'),
(116, 6, 'logout', 'User logged out', NULL, '2025-05-11 16:37:23'),
(117, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-11 16:37:29'),
(118, 6, 'login', 'User logged in with email: joyceernest54@gmail.com', NULL, '2025-05-11 16:39:03'),
(119, 6, 'logout', 'User logged out', NULL, '2025-05-11 17:30:15'),
(120, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-11 17:30:21'),
(121, 1, 'logout', 'User logged out', NULL, '2025-05-11 17:31:52'),
(122, 4, 'login', 'User logged in with email: steve@gmail.com', NULL, '2025-05-11 17:32:12'),
(123, 4, 'logout', 'User logged out', NULL, '2025-05-11 17:33:13'),
(124, 6, 'login', 'User logged in with email: joyceernest54@gmail.com', NULL, '2025-05-11 17:33:19'),
(125, 6, 'logout', 'User logged out', NULL, '2025-05-11 17:39:57'),
(126, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-11 17:40:06'),
(127, 1, 'logout', 'User logged out', NULL, '2025-05-11 17:49:16'),
(128, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-11 17:49:59'),
(129, 1, 'logout', 'User logged out', NULL, '2025-05-11 17:50:26'),
(130, 3, 'login', 'User logged in with email: sharoonie@gmail.com', NULL, '2025-05-11 17:50:35'),
(131, 3, 'login', 'User logged in with email: sharoonie@gmail.com', NULL, '2025-05-11 17:59:26'),
(132, 6, 'login', 'User logged in with email: joyceernest54@gmail.com', NULL, '2025-05-11 17:59:57'),
(133, 6, 'login', 'User logged in with email: joyceernest54@gmail.com', NULL, '2025-05-11 18:00:55'),
(134, 6, 'logout', 'User logged out', NULL, '2025-05-11 18:01:14'),
(135, 4, 'login', 'User logged in with email: steve@gmail.com', NULL, '2025-05-11 18:01:24'),
(136, 4, 'assign_loan', 'Assigned short-term loan of 8,000.00 to member ID 24', NULL, '2025-05-11 18:14:03'),
(137, 4, 'remove_loan', 'Removed short-term loan ID 4 for member ID 6', 6, '2025-05-11 18:19:26'),
(138, 4, 'update_loan', 'Updated short-term loan ID 12 for member ID 24', NULL, '2025-05-11 18:19:46'),
(139, 4, 'update_loan', 'Updated short_term loan ID 12 for member ID 24', NULL, '2025-05-11 18:20:59'),
(140, 4, 'remove_loan', 'Removed short-term loan ID 12 for member ID 24', NULL, '2025-05-11 18:33:54'),
(141, 4, 'assign_loan', 'Assigned short-term loan of 100,000.00 to member ID 24', NULL, '2025-05-11 18:34:24'),
(142, 4, 'update_loan', 'Updated short_term loan ID 13 for member ID 24', NULL, '2025-05-11 18:38:51'),
(143, 4, 'logout', 'User logged out', NULL, '2025-05-11 18:45:22'),
(144, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-11 18:45:32'),
(145, 1, 'delete_member', 'Deleted member ID 24', NULL, '2025-05-11 18:45:58'),
(146, 1, 'logout', 'User logged out', NULL, '2025-05-11 18:46:07'),
(147, 4, 'login', 'User logged in with email: steve@gmail.com', NULL, '2025-05-11 18:46:14'),
(148, 4, 'assign_loan', 'Assigned short-term loan of 50,000.00 to member ID 25', 25, '2025-05-11 18:46:49'),
(149, 4, 'add_payment', 'Added payment of 25,000.00 for short_term loan ID 14', 25, '2025-05-11 18:57:43'),
(150, 4, 'logout', 'User logged out', NULL, '2025-05-11 18:57:59'),
(151, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-11 18:58:07'),
(152, 1, 'logout', 'User logged out', NULL, '2025-05-11 19:11:21'),
(153, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-11 19:11:24'),
(154, 1, 'logout', 'User logged out', NULL, '2025-05-11 19:27:51'),
(155, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-11 19:27:54'),
(156, 1, 'delete_member', 'Deleted member ID 5', NULL, '2025-05-11 19:34:58'),
(157, 1, 'logout', 'User logged out', NULL, '2025-05-11 19:35:02'),
(158, 2, 'login', 'User logged in with email: sharoon@gmail.com', NULL, '2025-05-11 19:35:16'),
(159, 2, 'logout', 'User logged out', NULL, '2025-05-11 19:38:17'),
(160, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-11 19:38:23'),
(161, 1, 'assign_user_to_group', 'Assigned user ID 4 to group ID 3', NULL, '2025-05-11 19:39:04'),
(162, 1, 'logout', 'User logged out', NULL, '2025-05-11 19:39:11'),
(163, 4, 'login', 'User logged in with email: steve@gmail.com', NULL, '2025-05-11 19:39:19'),
(164, 4, 'logout', 'User logged out', NULL, '2025-05-11 19:39:47'),
(165, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-11 19:39:54'),
(166, 1, 'logout', 'User logged out', NULL, '2025-05-11 19:40:24'),
(167, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-11 19:40:29'),
(168, 1, 'logout', 'Admin logged out', NULL, '2025-05-11 19:40:35'),
(169, 6, 'login', 'User logged in with email: joyceernest54@gmail.com', NULL, '2025-05-11 19:40:41'),
(170, 6, 'logout', 'User logged out', NULL, '2025-05-11 19:43:38'),
(171, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-11 19:43:44'),
(172, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-11 19:44:45'),
(173, 1, 'update_settings', 'Updated system settings', NULL, '2025-05-11 19:53:38'),
(174, 1, 'logout', 'Admin logged out', NULL, '2025-05-11 19:53:52'),
(175, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-11 19:53:57'),
(176, 1, 'logout', 'Admin logged out', NULL, '2025-05-11 19:54:01'),
(177, 3, 'login', 'User logged in with email: sharoonie@gmail.com', NULL, '2025-05-11 19:54:10'),
(178, 3, 'add_payment', 'Added payment of 25,000.00 for short_term loan ID 7', 13, '2025-05-11 20:02:22'),
(179, 3, 'assign_loan', 'Assigned short-term loan of 70,000.00 to member ID 13', 13, '2025-05-11 20:11:55'),
(180, 3, 'add_payment', 'Added payment of 70,000.00 for short_term loan ID 15', 13, '2025-05-11 20:17:21'),
(181, 3, 'logout', 'User logged out', NULL, '2025-05-11 20:26:23'),
(182, 2, 'login', 'User logged in with email: sharoon@gmail.com', NULL, '2025-05-11 20:26:34'),
(183, 2, 'logout', 'User logged out', NULL, '2025-05-11 22:19:12'),
(184, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-11 22:19:24'),
(185, 1, 'logout', 'Admin logged out', NULL, '2025-05-11 22:28:56'),
(186, 6, 'login', 'User logged in with email: joyceernest54@gmail.com', NULL, '2025-05-11 22:29:04'),
(187, 6, 'assign_loan', 'Assigned short-term loan of 9,000.00 to member ID 29', 29, '2025-05-11 22:31:55'),
(188, 6, 'add_payment', 'Added payment of 9,000.00 for short_term loan ID 16', 29, '2025-05-11 22:32:35'),
(189, 6, 'logout', 'User logged out', NULL, '2025-05-11 22:33:06'),
(190, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-11 22:33:12'),
(191, 1, 'logout', 'Admin logged out', NULL, '2025-05-11 22:34:20'),
(192, 6, 'login', 'User logged in with email: joyceernest54@gmail.com', NULL, '2025-05-11 22:34:27'),
(193, 6, 'assign_loan', 'Assigned short-term loan of 29,000.00 to member ID 30', 30, '2025-05-11 22:36:44'),
(194, 6, 'update_loan', 'Updated short-term loan ID 17 for member ID 30', 30, '2025-05-11 22:37:08'),
(195, 6, 'add_payment', 'Added payment of 18,000.00 for short_term loan ID 17', 30, '2025-05-11 22:37:41'),
(196, 6, 'add_payment', 'Added payment of 8,000.00 for short_term loan ID 17', 30, '2025-05-11 22:38:30'),
(197, 6, 'add_payment', 'Added payment of 1,500.00 for short_term loan ID 17', 30, '2025-05-11 23:19:02'),
(198, 6, 'logout', 'User logged out', NULL, '2025-05-11 23:19:27'),
(199, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-11 23:19:32'),
(200, 1, 'logout', 'User logged out', NULL, '2025-05-11 23:21:31'),
(201, 6, 'login', 'User logged in with email: joyceernest54@gmail.com', NULL, '2025-05-11 23:21:38'),
(202, 6, 'logout', 'User logged out', NULL, '2025-05-11 23:21:53'),
(203, 3, 'login', 'User logged in with email: sharoonie@gmail.com', NULL, '2025-05-11 23:22:00'),
(204, 3, 'add_booster', 'Added booster of 16,000.00 for member ID 32', 32, '2025-05-11 23:23:38'),
(205, 3, 'update_booster', 'Updated booster record ID 8 for member ID 32', 32, '2025-05-11 23:24:17'),
(206, 3, 'logout', 'User logged out', NULL, '2025-05-11 23:27:06'),
(207, 4, 'login', 'User logged in with email: steve@gmail.com', NULL, '2025-05-11 23:27:20'),
(208, 4, 'assign_loan', 'Assigned long-term loan of 50,000.00 to member ID 34', 34, '2025-05-11 23:29:38'),
(209, 4, 'logout', 'User logged out', NULL, '2025-05-11 23:29:57'),
(210, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-11 23:30:06'),
(211, 1, 'logout', 'Admin logged out', NULL, '2025-05-11 23:35:15'),
(212, 6, 'login', 'User logged in with email: joyceernest54@gmail.com', NULL, '2025-05-11 23:35:21'),
(213, 6, 'logout', 'User logged out', NULL, '2025-05-11 23:51:57'),
(214, 6, 'login', 'User logged in with email: joyceernest54@gmail.com', NULL, '2025-05-11 23:52:01'),
(215, 6, 'remove_loan', 'Removed short-term loan ID 11 for member ID 14', 14, '2025-05-12 00:02:27'),
(216, 6, 'remove_loan', 'Removed short-term loan ID 17 for member ID 30', 30, '2025-05-12 00:02:49'),
(217, 6, 'assign_loan', 'Assigned long-term loan of 80,000.00 to member ID 45', 45, '2025-05-12 00:26:51'),
(218, 6, 'remove_loan', 'Removed long-term loan ID 3 for member ID 45', 45, '2025-05-12 00:27:10'),
(219, 6, 'logout', 'User logged out', NULL, '2025-05-12 00:27:23'),
(220, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-12 00:27:29'),
(221, 1, 'update_settings', 'Updated system settings', NULL, '2025-05-12 00:27:43'),
(222, 1, 'logout', 'Admin logged out', NULL, '2025-05-12 00:27:48'),
(223, 6, 'login', 'User logged in with email: joyceernest54@gmail.com', NULL, '2025-05-12 00:27:54'),
(224, 6, 'assign_loan', 'Assigned long-term loan of 20,000.00 to member ID 45', 45, '2025-05-12 00:28:24'),
(225, 6, 'remove_loan', 'Removed long-term loan ID 4 for member ID 45', 45, '2025-05-12 00:42:31'),
(226, 6, 'assign_loan', 'Assigned long-term loan of 30,000.00 to member ID 45', 45, '2025-05-12 00:44:05'),
(227, 6, 'add_payment', 'Added payment of 15,000.00 for long_term loan ID 5', 45, '2025-05-12 00:44:52'),
(228, 6, 'update_loan', 'Updated long-term loan ID 5 for member ID 45', 45, '2025-05-12 00:45:29'),
(229, 6, 'assign_project', 'Assigned project \'School Fees\' with amount 90,000.00 to member ID 22', 22, '2025-05-12 00:59:44'),
(230, 6, 'logout', 'User logged out', NULL, '2025-05-12 01:00:29'),
(231, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-12 01:00:36'),
(232, 1, 'logout', 'User logged out', NULL, '2025-05-12 01:04:46'),
(233, 6, 'login', 'User logged in with email: joyceernest54@gmail.com', NULL, '2025-05-12 01:04:51'),
(234, 6, 'logout', 'User logged out', NULL, '2025-05-12 01:05:07'),
(235, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-12 01:05:16'),
(236, 1, 'logout', 'Admin logged out', NULL, '2025-05-12 01:05:20'),
(237, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-12 01:19:44'),
(238, 1, 'logout', 'Admin logged out', NULL, '2025-05-12 01:19:51'),
(239, 7, 'signup', 'User signed up with email: robertmasaka600@gmail.com', NULL, '2025-05-12 01:32:33'),
(240, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-12 01:32:38'),
(241, 1, 'logout', 'Admin logged out', NULL, '2025-05-12 01:32:48'),
(242, 7, 'login', 'User logged in with email: robertmasaka600@gmail.com', NULL, '2025-05-12 01:32:54'),
(243, 7, 'add_booster', 'Added booster of 70,000.00 for member ID 46', 46, '2025-05-12 01:34:38'),
(244, 7, 'assign_loan', 'Assigned short-term loan of 30,000.00 to member ID 46', 46, '2025-05-12 01:35:00'),
(245, 7, 'add_payment', 'Added payment of 14,555.00 for short_term loan ID 18', 46, '2025-05-12 01:35:54'),
(246, 7, 'logout', 'User logged out', NULL, '2025-05-12 01:36:29'),
(247, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-12 01:36:36'),
(248, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-12 10:37:55'),
(249, 1, 'logout', 'Admin logged out', NULL, '2025-05-12 11:29:54'),
(250, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-12 11:30:04'),
(251, 1, 'logout', 'Admin logged out', NULL, '2025-05-12 11:30:15'),
(252, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-12 11:30:20'),
(253, 1, 'logout', 'Admin logged out', NULL, '2025-05-12 11:33:35'),
(254, 8, 'login', 'User logged in with email: lion@gmail.com', NULL, '2025-05-12 11:34:25'),
(255, 8, 'logout', 'User logged out', NULL, '2025-05-12 11:34:56'),
(256, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-12 11:35:07'),
(257, 1, 'assign_user_to_group', 'Assigned user ID 8 to group ID 1', NULL, '2025-05-12 11:36:08'),
(258, 1, 'logout', 'User logged out', NULL, '2025-05-12 11:36:12'),
(259, 8, 'login', 'User logged in with email: lion@gmail.com', NULL, '2025-05-12 11:36:22'),
(260, 8, 'add_booster', 'Added booster of 600.00 for member ID 47', 47, '2025-05-12 11:40:31'),
(261, 8, 'update_booster', 'Updated booster record ID 10 for member ID 47', 47, '2025-05-12 11:41:11'),
(262, 8, 'assign_loan', 'Assigned short-term loan of 4,000.00 to member ID 47', 47, '2025-05-12 12:03:58'),
(263, 8, 'update_loan', 'Updated short-term loan ID 19 for member ID 47', 47, '2025-05-12 12:04:30'),
(264, 8, 'add_payment', 'Added payment of 2,500.00 for short_term loan ID 19', 47, '2025-05-12 12:05:47'),
(265, 8, 'add_payment', 'Added payment of 500.00 for short_term loan ID 19', 47, '2025-05-12 12:08:35'),
(266, 8, 'remove_loan', 'Removed short-term loan ID 19 for member ID 47', 47, '2025-05-12 12:09:30'),
(267, 8, 'assign_loan', 'Assigned long-term loan of 1,800.00 to member ID 47', 47, '2025-05-12 12:10:32'),
(268, 8, 'add_payment', 'Added payment of 800.00 for long_term loan ID 6', 47, '2025-05-12 12:15:57'),
(269, 8, 'assign_project', 'Assigned project \'School Fees\' with amount 50,000.00 to member ID 1', NULL, '2025-05-12 12:16:58'),
(270, 8, 'logout', 'User logged out', NULL, '2025-05-12 12:17:52'),
(271, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-12 12:18:01'),
(272, 1, 'logout', 'User logged out', NULL, '2025-05-12 12:29:31'),
(273, 8, 'login', 'User logged in with email: lion@gmail.com', NULL, '2025-05-12 12:29:55'),
(274, 8, 'logout', 'User logged out', NULL, '2025-05-12 12:30:10'),
(275, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-12 12:30:13'),
(276, 1, 'assign_user_to_group', 'Assigned user ID 8 to group ID 15', NULL, '2025-05-12 12:30:57'),
(277, 1, 'logout', 'User logged out', NULL, '2025-05-12 12:31:04'),
(278, 8, 'login', 'User logged in with email: lion@gmail.com', NULL, '2025-05-12 12:31:28'),
(279, 8, 'logout', 'User logged out', NULL, '2025-05-12 12:31:43'),
(280, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-12 12:32:08'),
(281, 1, 'delete_member', 'Deleted member ID 1', NULL, '2025-05-12 12:32:35'),
(282, 1, 'delete_member', 'Deleted member ID 39', NULL, '2025-05-12 12:32:53'),
(283, 1, 'logout', 'User logged out', NULL, '2025-05-12 12:32:55'),
(284, 8, 'login', 'User logged in with email: lion@gmail.com', NULL, '2025-05-12 12:33:10'),
(285, 8, 'logout', 'User logged out', NULL, '2025-05-12 12:33:43'),
(286, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-12 12:33:46'),
(287, 1, 'logout', 'Admin logged out', NULL, '2025-05-12 12:34:33'),
(288, 8, 'login', 'User logged in with email: lion@gmail.com', NULL, '2025-05-12 12:35:09'),
(289, 8, 'logout', 'User logged out', NULL, '2025-05-12 12:36:33'),
(290, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-12 12:36:37'),
(291, 1, 'logout', 'User logged out', NULL, '2025-05-12 12:40:01'),
(292, 8, 'login', 'User logged in with email: lion@gmail.com', NULL, '2025-05-12 12:40:31'),
(293, 8, 'assign_project', 'Assigned project \'Building a tank\' with amount 30,000.00 to member ID 47', 47, '2025-05-12 12:41:14'),
(294, 8, 'logout', 'User logged out', NULL, '2025-05-12 12:41:34'),
(295, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-12 12:41:37'),
(296, 1, 'logout', 'User logged out', NULL, '2025-05-12 12:42:13'),
(297, 8, 'login', 'User logged in with email: lion@gmail.com', NULL, '2025-05-12 12:42:27'),
(298, 8, 'update_project', 'Updated project ID 10 to \'Building a tank\' with amount 35,000.00 for member ID 47', 47, '2025-05-12 12:42:49'),
(299, 8, 'logout', 'User logged out', NULL, '2025-05-12 12:43:01'),
(300, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-12 12:43:05'),
(301, 1, 'logout', 'User logged out', NULL, '2025-05-12 12:43:27'),
(302, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-12 12:44:22'),
(303, 1, 'logout', 'User logged out', NULL, '2025-05-12 12:47:37'),
(304, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-12 15:29:04'),
(305, 1, 'logout', 'Admin logged out', NULL, '2025-05-12 15:39:31'),
(306, 9, 'login', 'User logged in with email: wema@gmail.com', NULL, '2025-05-12 15:40:14'),
(307, 9, 'add_booster', 'Added booster of 50,000.00 for member ID 48', 48, '2025-05-12 15:47:51'),
(308, 9, 'assign_loan', 'Assigned short-term loan of 13,500.00 to member ID 48', 48, '2025-05-12 15:48:47'),
(309, 9, 'add_payment', 'Added payment of 3,000.00 for short_term loan ID 20', 48, '2025-05-12 15:50:11'),
(310, 9, 'assign_loan', 'Assigned long-term loan of 45,000.00 to member ID 48', 48, '2025-05-12 15:52:28'),
(311, 9, 'add_payment', 'Added payment of 10,500.00 for short_term loan ID 20', 48, '2025-05-12 15:56:53'),
(312, 9, 'add_payment', 'Added payment of 30,000.00 for long_term loan ID 7', 48, '2025-05-12 15:57:27'),
(313, 9, 'assign_project', 'Assigned project \'Building a tank\' with amount 40,000.00 to member ID 48', 48, '2025-05-12 15:58:13'),
(314, 9, 'logout', 'User logged out', NULL, '2025-05-12 15:58:58'),
(315, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-12 15:59:07'),
(316, 1, 'assign_user_to_group', 'Assigned user ID 4 to group ID 20', NULL, '2025-05-12 16:02:01'),
(317, 1, 'logout', 'User logged out', NULL, '2025-05-12 16:02:58'),
(318, 4, 'login', 'User logged in with email: steve@gmail.com', NULL, '2025-05-12 16:03:10'),
(319, 4, 'logout', 'User logged out', NULL, '2025-05-12 16:04:02'),
(320, 9, 'login', 'User logged in with email: wema@gmail.com', NULL, '2025-05-12 16:04:09'),
(321, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-13 11:14:58'),
(322, 1, 'logout', 'Admin logged out', NULL, '2025-05-13 11:32:12'),
(323, 4, 'login', 'User logged in with email: steve@gmail.com', NULL, '2025-05-13 11:32:20'),
(324, 4, 'add_booster', 'Added booster of 30,000.00 for member ID 49', 49, '2025-05-13 11:33:51'),
(325, 4, 'assign_loan', 'Assigned short-term loan of 30,400.00 to member ID 49', 49, '2025-05-13 11:34:22'),
(326, 4, 'add_booster', 'Added booster of 30,000.00 for member ID 50', 50, '2025-05-13 11:35:52'),
(327, 4, 'assign_loan', 'Assigned short-term loan of 32,000.00 to member ID 50', 50, '2025-05-13 11:36:57'),
(328, 4, 'logout', 'User logged out', NULL, '2025-05-13 11:37:30'),
(329, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-13 11:37:51'),
(330, 1, 'logout', 'User logged out', NULL, '2025-05-13 11:43:31'),
(331, 4, 'login', 'User logged in with email: steve@gmail.com', NULL, '2025-05-13 11:43:42'),
(332, 4, 'logout', 'User logged out', NULL, '2025-05-13 11:43:54'),
(333, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-13 11:50:01'),
(334, 1, 'logout', 'Admin logged out', NULL, '2025-05-13 11:51:30'),
(335, 5, 'login', 'User logged in with email: gilbert@gmail.com', NULL, '2025-05-13 11:51:35'),
(336, 5, 'logout', 'User logged out', NULL, '2025-05-13 11:52:12'),
(337, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-13 11:52:21'),
(338, 1, 'logout', 'Admin logged out', NULL, '2025-05-13 11:52:59'),
(339, 9, 'login', 'User logged in with email: wema@gmail.com', NULL, '2025-05-13 11:53:07'),
(340, 9, 'add_booster', 'Added booster of 40,000.00 for member ID 51', 51, '2025-05-13 11:54:31'),
(341, 9, 'assign_loan', 'Assigned short-term loan of 40,000.00 to member ID 51', 51, '2025-05-13 11:54:52'),
(342, 9, 'logout', 'User logged out', NULL, '2025-05-13 11:55:01'),
(343, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-13 11:55:09'),
(344, 1, 'logout', 'User logged out', NULL, '2025-05-13 12:05:40'),
(345, 5, 'login', 'User logged in with email: gilbert@gmail.com', NULL, '2025-05-13 12:05:47'),
(346, 5, 'logout', 'User logged out', NULL, '2025-05-13 12:08:32'),
(347, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-13 12:08:41'),
(348, 1, 'logout', 'User logged out', NULL, '2025-05-13 12:10:52'),
(349, 6, 'login', 'User logged in with email: joyceernest54@gmail.com', NULL, '2025-05-13 12:11:00'),
(350, 6, 'remove_loan', 'Removed long-term loan ID 5 for member ID 45', 45, '2025-05-13 12:11:34'),
(351, 6, 'assign_loan', 'Assigned long-term loan of 30,000.00 to member ID 45', 45, '2025-05-13 12:11:53'),
(352, 6, 'assign_loan', 'Assigned long-term loan of 40,000.00 to member ID 45', 45, '2025-05-13 12:29:39'),
(353, 6, 'assign_loan', 'Assigned long-term loan of 40,000.00 to member ID 45', 45, '2025-05-13 12:51:40'),
(354, 6, 'assign_loan', 'Assigned long-term loan of 60,000.00 to member ID 45', 45, '2025-05-13 13:09:48'),
(355, 6, 'add_payment', 'Added payment of 40,000.00 for long_term loan ID 11', 45, '2025-05-13 13:10:29'),
(356, 6, 'add_payment', 'Added payment of 20,000.00 for long_term loan ID 11', 45, '2025-05-13 13:11:45'),
(357, 6, 'logout', 'User logged out', NULL, '2025-05-13 13:12:04'),
(358, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-13 13:12:12'),
(359, 1, 'logout', 'Admin logged out', NULL, '2025-05-13 13:17:03'),
(360, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-13 13:17:06'),
(361, 1, 'logout', 'Admin logged out', NULL, '2025-05-13 13:19:07'),
(362, 6, 'login', 'User logged in with email: joyceernest54@gmail.com', NULL, '2025-05-13 13:19:14'),
(363, 6, 'assign_loan', 'Assigned short-term loan of 30,000.00 to member ID 20', 20, '2025-05-13 13:19:36'),
(364, 6, 'add_payment', 'Added payment of 15,000.00 for short_term loan ID 24', 20, '2025-05-13 13:20:05'),
(365, 6, 'assign_loan', 'Assigned long-term loan of 45,000.00 to member ID 53', 53, '2025-05-13 13:26:40'),
(366, 6, 'add_payment', 'Added payment of 30,000.00 for loan ID 12 (long_term)', 53, '2025-05-13 14:09:56'),
(367, 6, 'logout', 'User logged out', NULL, '2025-05-13 14:10:08'),
(368, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-13 14:10:15'),
(369, 1, 'logout', 'Admin logged out', NULL, '2025-05-13 14:15:03'),
(370, 6, 'login', 'User logged in with email: joyceernest54@gmail.com', NULL, '2025-05-13 14:15:14'),
(371, 6, 'add_payment', 'Added payment of 3,000.00 for loan ID 12 (long_term)', 53, '2025-05-13 14:15:56'),
(372, 6, 'logout', 'User logged out', NULL, '2025-05-13 14:19:57'),
(373, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-13 14:20:04'),
(374, 1, 'logout', 'Admin logged out', NULL, '2025-05-13 14:42:32'),
(375, 6, 'login', 'User logged in with email: joyceernest54@gmail.com', NULL, '2025-05-13 14:42:38'),
(376, 6, 'add_booster', 'Added booster of 50,000.00 for member ID 54', 54, '2025-05-13 14:45:06'),
(377, 6, 'assign_loan', 'Assigned short-term loan of 40,000.00 to member ID 54', 54, '2025-05-13 14:45:36'),
(378, 6, 'add_payment', 'Added payment of 30,000.00 for loan ID 25 (short_term)', 54, '2025-05-13 14:46:31'),
(379, 6, 'add_booster', 'Added booster of 5,100.00 for member ID 55', 55, '2025-05-13 14:49:11'),
(380, 6, 'assign_loan', 'Assigned long-term loan of 30,000.00 to member ID 56', 56, '2025-05-13 14:55:51'),
(381, 6, 'assign_loan', 'Assigned long-term loan of 60,000.00 to member ID 57', 57, '2025-05-13 14:59:45'),
(382, 6, 'add_payment', 'Added payment of 60,000.00 for loan ID 14 (long_term)', 57, '2025-05-13 15:00:10'),
(383, 6, 'logout', 'User logged out', NULL, '2025-05-13 15:00:29'),
(384, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-13 15:00:35'),
(385, 1, 'logout', 'User logged out', NULL, '2025-05-13 15:06:37'),
(386, 5, 'login', 'User logged in with email: gilbert@gmail.com', NULL, '2025-05-13 15:06:43'),
(387, 5, 'logout', 'User logged out', NULL, '2025-05-13 15:22:25'),
(388, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-13 15:22:35'),
(389, 1, 'logout', 'Admin logged out', NULL, '2025-05-13 15:23:37'),
(390, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-13 15:23:44'),
(391, 1, 'logout', 'Admin logged out', NULL, '2025-05-13 15:23:49'),
(392, 5, 'login', 'User logged in with email: gilbert@gmail.com', NULL, '2025-05-13 15:23:58'),
(393, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-14 00:56:38'),
(394, 1, 'logout', 'Admin logged out', NULL, '2025-05-14 01:02:49'),
(395, 5, 'login', 'User logged in with email: gilbert@gmail.com', NULL, '2025-05-14 01:03:05'),
(396, 5, 'add_booster', 'Added booster of 3,000.00 for member ID 61', 61, '2025-05-14 01:06:46'),
(397, 5, 'assign_loan', 'Assigned short-term loan of 40,000.00 to member ID 61', 61, '2025-05-14 01:07:15'),
(398, 5, 'assign_loan', 'Assigned long-term loan of 30,000.00 to member ID 61', 61, '2025-05-14 01:08:37'),
(399, 5, 'logout', 'User logged out', NULL, '2025-05-14 01:08:45'),
(400, 5, 'login', 'User logged in with email: gilbert@gmail.com', NULL, '2025-05-14 01:08:49'),
(401, 5, 'assign_project', 'Assigned project \'Home\' with amount 45,000.00 to member ID 61', 61, '2025-05-14 01:09:17'),
(402, 5, 'logout', 'User logged out', NULL, '2025-05-14 01:12:32'),
(403, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-14 01:12:41'),
(404, 1, 'login', 'User logged in with email: masakarobert966@gmail.com', NULL, '2025-05-14 12:18:34'),
(405, 1, 'logout', 'Admin logged out', NULL, '2025-05-14 12:18:40'),
(406, 6, 'login', 'User logged in with email: joyceernest54@gmail.com', NULL, '2025-05-14 12:18:46'),
(407, 6, 'add_payment', 'Added payment of 900.00 for loan ID 14 (long_term)', 57, '2025-05-14 12:19:24'),
(408, 6, 'assign_loan', 'Assigned long-term loan of 40,000.00 to member ID 66', 66, '2025-05-14 12:24:37');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `boosters`
--
ALTER TABLE `boosters`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_boosters_member_id` (`member_id`);

--
-- Indexes for table `groups`
--
ALTER TABLE `groups`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `group_name` (`group_name`),
  ADD KEY `fk_groups_created_by` (`created_by`);

--
-- Indexes for table `loan_payments`
--
ALTER TABLE `loan_payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `member_id` (`member_id`),
  ADD KEY `group_id` (`group_id`);

--
-- Indexes for table `long_term_loan`
--
ALTER TABLE `long_term_loan`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_long_term_loan_member_id` (`member_id`),
  ADD KEY `fk_long_term_loan_group_id` (`group_id`),
  ADD KEY `idx_long_term_loan_status` (`status`);

--
-- Indexes for table `long_term_loan_payments`
--
ALTER TABLE `long_term_loan_payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `loan_id` (`loan_id`),
  ADD KEY `member_id` (`member_id`),
  ADD KEY `group_id` (`group_id`);

--
-- Indexes for table `members`
--
ALTER TABLE `members`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `id_no` (`id_no`),
  ADD KEY `fk_members_group_id` (`group_id`);

--
-- Indexes for table `projects`
--
ALTER TABLE `projects`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_projects_member_id` (`member_id`),
  ADD KEY `fk_projects_group_id` (`group_id`),
  ADD KEY `fk_projects_assigned_by` (`assigned_by`);

--
-- Indexes for table `savings_paid`
--
ALTER TABLE `savings_paid`
  ADD PRIMARY KEY (`id`),
  ADD KEY `member_id` (`member_id`);

--
-- Indexes for table `short_term_loan`
--
ALTER TABLE `short_term_loan`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_short_term_loan_member_id` (`member_id`),
  ADD KEY `fk_short_term_loan_group_id` (`group_id`),
  ADD KEY `idx_short_term_loan_status` (`status`);

--
-- Indexes for table `short_term_loan_payments`
--
ALTER TABLE `short_term_loan_payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `loan_id` (`loan_id`),
  ADD KEY `member_id` (`member_id`),
  ADD KEY `group_id` (`group_id`);

--
-- Indexes for table `system_settings`
--
ALTER TABLE `system_settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `setting_name` (`setting_name`),
  ADD KEY `updated_by` (`updated_by`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `user_activities`
--
ALTER TABLE `user_activities`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_user_activities_user_id` (`user_id`),
  ADD KEY `fk_user_activities_member_id` (`member_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `boosters`
--
ALTER TABLE `boosters`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `groups`
--
ALTER TABLE `groups`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=25;

--
-- AUTO_INCREMENT for table `loan_payments`
--
ALTER TABLE `loan_payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `long_term_loan`
--
ALTER TABLE `long_term_loan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `long_term_loan_payments`
--
ALTER TABLE `long_term_loan_payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `members`
--
ALTER TABLE `members`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=67;

--
-- AUTO_INCREMENT for table `projects`
--
ALTER TABLE `projects`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `savings_paid`
--
ALTER TABLE `savings_paid`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=27;

--
-- AUTO_INCREMENT for table `short_term_loan`
--
ALTER TABLE `short_term_loan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=27;

--
-- AUTO_INCREMENT for table `short_term_loan_payments`
--
ALTER TABLE `short_term_loan_payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=23;

--
-- AUTO_INCREMENT for table `system_settings`
--
ALTER TABLE `system_settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `user_activities`
--
ALTER TABLE `user_activities`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=409;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `boosters`
--
ALTER TABLE `boosters`
  ADD CONSTRAINT `boosters_ibfk_1` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`),
  ADD CONSTRAINT `fk_boosters_member_id` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `groups`
--
ALTER TABLE `groups`
  ADD CONSTRAINT `fk_groups_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `groups_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `loan_payments`
--
ALTER TABLE `loan_payments`
  ADD CONSTRAINT `loan_payments_ibfk_1` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `loan_payments_ibfk_2` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `long_term_loan`
--
ALTER TABLE `long_term_loan`
  ADD CONSTRAINT `fk_long_term_loan_group_id` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_long_term_loan_member_id` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `long_term_loan_payments`
--
ALTER TABLE `long_term_loan_payments`
  ADD CONSTRAINT `long_term_loan_payments_ibfk_1` FOREIGN KEY (`loan_id`) REFERENCES `long_term_loan` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `long_term_loan_payments_ibfk_2` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `long_term_loan_payments_ibfk_3` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `members`
--
ALTER TABLE `members`
  ADD CONSTRAINT `fk_members_group_id` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `members_ibfk_1` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`);

--
-- Constraints for table `projects`
--
ALTER TABLE `projects`
  ADD CONSTRAINT `fk_projects_assigned_by` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_projects_group_id` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_projects_member_id` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `savings_paid`
--
ALTER TABLE `savings_paid`
  ADD CONSTRAINT `savings_paid_ibfk_1` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`);

--
-- Constraints for table `short_term_loan`
--
ALTER TABLE `short_term_loan`
  ADD CONSTRAINT `fk_short_term_loan_group_id` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_short_term_loan_member_id` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `short_term_loan_payments`
--
ALTER TABLE `short_term_loan_payments`
  ADD CONSTRAINT `short_term_loan_payments_ibfk_1` FOREIGN KEY (`loan_id`) REFERENCES `short_term_loan` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `short_term_loan_payments_ibfk_2` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `short_term_loan_payments_ibfk_3` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `system_settings`
--
ALTER TABLE `system_settings`
  ADD CONSTRAINT `system_settings_ibfk_1` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `user_activities`
--
ALTER TABLE `user_activities`
  ADD CONSTRAINT `fk_user_activities_member_id` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_user_activities_user_id` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `user_activities_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `user_activities_ibfk_2` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
