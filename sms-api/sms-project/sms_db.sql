-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 04, 2026 at 02:51 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `sms_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `assessments`
--

CREATE TABLE `assessments` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `term_id` int(11) NOT NULL,
  `enrolled_units` int(11) NOT NULL DEFAULT 0,
  `tuition_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `misc_fees` decimal(10,2) NOT NULL DEFAULT 1500.00,
  `scholarship_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `balance` decimal(10,2) NOT NULL DEFAULT 0.00,
  `status` enum('Unpaid','Partial','Paid') NOT NULL DEFAULT 'Unpaid',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `assessments`
--

INSERT INTO `assessments` (`id`, `student_id`, `term_id`, `enrolled_units`, `tuition_amount`, `misc_fees`, `scholarship_amount`, `balance`, `status`, `updated_at`) VALUES
(1, 4, 1, 3, 1500.00, 1500.00, 0.00, 2500.00, 'Partial', '2026-12-03 05:13:46');

-- --------------------------------------------------------

--
-- Table structure for table `attendance`
--

CREATE TABLE `attendance` (
  `id` int(11) NOT NULL,
  `enrollment_id` int(11) NOT NULL,
  `attendance_date` date NOT NULL,
  `status` enum('P','A','L','E') NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `document_requests`
--

CREATE TABLE `document_requests` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `document_type` enum('TOR','COR','Good Moral') NOT NULL,
  `copies` int(11) NOT NULL,
  `purpose` varchar(150) NOT NULL,
  `status` enum('Pending Clearance','Processing','Ready for Pick-up','Released') NOT NULL DEFAULT 'Pending Clearance',
  `processed_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `document_requests`
--

INSERT INTO `document_requests` (`id`, `student_id`, `document_type`, `copies`, `purpose`, `status`, `processed_by`, `created_at`, `updated_at`) VALUES
(1, 4, 'COR', 1, 'Enrollment copy', 'Pending Clearance', NULL, '2026-12-03 05:50:15', '2026-12-03 05:50:15'),
(2, 4, 'COR', 1, 'Enrollment copy', 'Pending Clearance', NULL, '2026-12-03 05:56:34', '2026-12-03 05:56:34');

-- --------------------------------------------------------

--
-- Table structure for table `enrollments`
--

CREATE TABLE `enrollments` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `section_id` int(11) NOT NULL,
  `enrollment_type` enum('Regular','Tagged') NOT NULL,
  `status` enum('Enrolled','Pending Tagging','Rejected','Dropped') NOT NULL,
  `approved_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `enrollments`
--

INSERT INTO `enrollments` (`id`, `student_id`, `section_id`, `enrollment_type`, `status`, `approved_by`, `created_at`) VALUES
(1, 4, 1, 'Regular', 'Enrolled', NULL, '2026-12-02 13:41:19');

-- --------------------------------------------------------

--
-- Table structure for table `grades`
--

CREATE TABLE `grades` (
  `id` int(11) NOT NULL,
  `enrollment_id` int(11) NOT NULL,
  `midterm` decimal(5,2) DEFAULT NULL,
  `final` decimal(5,2) DEFAULT NULL,
  `gwa` decimal(4,2) DEFAULT NULL,
  `standing` varchar(30) DEFAULT NULL,
  `encoded_by` int(11) NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `grades`
--

INSERT INTO `grades` (`id`, `enrollment_id`, `midterm`, `final`, `gwa`, `standing`, `encoded_by`, `updated_at`) VALUES
(1, 1, 95.00, 96.00, 1.25, 'President\'s Lister', 2, '2026-12-03 05:15:11');

-- --------------------------------------------------------

--
-- Table structure for table `password_reset_requests`
--

CREATE TABLE `password_reset_requests` (
  `id` int(11) NOT NULL,
  `email` varchar(100) NOT NULL,
  `requested_at` bigint(20) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `payments`
--

CREATE TABLE `payments` (
  `id` int(11) NOT NULL,
  `assessment_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `currency` varchar(10) NOT NULL DEFAULT 'PHP',
  `gateway_ref` varchar(64) NOT NULL,
  `or_number` varchar(40) NOT NULL,
  `status` enum('Succeeded','Pending','Failed') NOT NULL DEFAULT 'Succeeded',
  `paid_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `payments`
--

INSERT INTO `payments` (`id`, `assessment_id`, `amount`, `currency`, `gateway_ref`, `or_number`, `status`, `paid_at`) VALUES
(1, 1, 500.00, 'PHP', 'SBX-A0CB1D57DEF2', 'OR-20261203-AF7D66', 'Succeeded', '2026-12-03 05:13:46');

-- --------------------------------------------------------

--
-- Table structure for table `schedules`
--

CREATE TABLE `schedules` (
  `id` int(11) NOT NULL,
  `section_id` int(11) NOT NULL,
  `faculty_id` int(11) NOT NULL,
  `day` enum('Mon','Tue','Wed','Thu','Fri','Sat') NOT NULL,
  `start_min` int(11) NOT NULL,
  `end_min` int(11) NOT NULL,
  `room` varchar(20) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `schedules`
--

INSERT INTO `schedules` (`id`, `section_id`, `faculty_id`, `day`, `start_min`, `end_min`, `room`) VALUES
(1, 2, 3, 'Tue', 480, 600, 'R102'),
(2, 6, 3, 'Mon', 540, 660, 'R103'),
(3, 1, 2, 'Mon', 480, 600, 'R101');

-- --------------------------------------------------------

--
-- Table structure for table `sections`
--

CREATE TABLE `sections` (
  `id` int(11) NOT NULL,
  `term_id` int(11) NOT NULL,
  `subject_code` varchar(20) NOT NULL,
  `subject_title` varchar(100) NOT NULL,
  `units` int(11) NOT NULL,
  `capacity` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `sections`
--

INSERT INTO `sections` (`id`, `term_id`, `subject_code`, `subject_title`, `units`, `capacity`) VALUES
(1, 1, 'IT101', 'Introduction to Programming', 3, 40),
(2, 1, 'IT102', 'Web Development', 3, 40),
(3, 2, 'IT103', 'Database Systems (closed)', 3, 40),
(4, 1, 'IT104', 'Networking (full, for tests)', 3, 0),
(5, 1, 'ZZ999', 'Unit Limit Test', 24, 40),
(6, 1, 'IT106', 'Data Structures', 3, 40),
(7, 1, 'IT107', 'Systems Analysis', 3, 40);

-- --------------------------------------------------------

--
-- Table structure for table `sessions`
--

CREATE TABLE `sessions` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `last_activity` bigint(20) NOT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `sessions`
--

INSERT INTO `sessions` (`id`, `user_id`, `last_activity`, `active`) VALUES
(1, 4, 1796274855, 1),
(2, 2, 1796274911, 1),
(3, 3, 1796274868, 1),
(4, 1, 1796274997, 1),
(5, 4, 1796278400, 1),
(6, 8, 1796279325, 1);

-- --------------------------------------------------------

--
-- Table structure for table `terms`
--

CREATE TABLE `terms` (
  `id` int(11) NOT NULL,
  `school_year` varchar(30) NOT NULL,
  `enroll_start` datetime NOT NULL,
  `enroll_end` datetime NOT NULL,
  `add_drop_deadline` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `terms`
--

INSERT INTO `terms` (`id`, `school_year`, `enroll_start`, `enroll_end`, `add_drop_deadline`) VALUES
(1, '2026-2027 1st Sem', '2026-11-02 21:41:19', '2027-01-31 21:41:19', '2027-03-02 21:41:19'),
(2, '2026-2027 Summer', '2026-08-04 21:41:19', '2026-10-03 21:41:19', '2026-11-02 21:41:19');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `school_id` varchar(20) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('Student','Faculty','Registrar','Cashier','Admin') NOT NULL,
  `student_type` enum('Regular','Irregular','Transferee') NOT NULL DEFAULT 'Regular',
  `failed_attempts` int(11) NOT NULL DEFAULT 0,
  `locked_until` bigint(20) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `school_id`, `full_name`, `email`, `password_hash`, `role`, `student_type`, `failed_attempts`, `locked_until`, `created_at`) VALUES
(1, 'ADM-0001', 'Ana Admin', 'admin@school.edu', '$2y$10$xi969.3khg3.TRQVK3P24.oh8D8Fhceh/3xAe2eqwycesTTo6mR/G', 'Admin', 'Regular', 0, 0, '2026-12-02 13:41:19'),
(2, 'FAC-0001', 'Fred Faculty', 'faculty@school.edu', '$2y$10$xi969.3khg3.TRQVK3P24.oh8D8Fhceh/3xAe2eqwycesTTo6mR/G', 'Faculty', 'Regular', 0, 0, '2026-12-02 13:41:19'),
(3, 'FAC-0002', 'Fiona Faculty', 'faculty2@school.edu', '$2y$10$xi969.3khg3.TRQVK3P24.oh8D8Fhceh/3xAe2eqwycesTTo6mR/G', 'Faculty', 'Regular', 0, 0, '2026-12-02 13:41:19'),
(4, '2024-0001', 'Sam Student', 'student@school.edu', '$2y$10$xi969.3khg3.TRQVK3P24.oh8D8Fhceh/3xAe2eqwycesTTo6mR/G', 'Student', 'Regular', 0, 0, '2026-12-02 13:41:19'),
(5, '2024-0002', 'Irene Irregular', 'irregular@school.edu', '$2y$10$xi969.3khg3.TRQVK3P24.oh8D8Fhceh/3xAe2eqwycesTTo6mR/G', 'Student', 'Irregular', 0, 0, '2026-12-02 13:41:19'),
(6, 'REG-0001', 'Rita Registrar', 'registrar@school.edu', '$2y$10$xi969.3khg3.TRQVK3P24.oh8D8Fhceh/3xAe2eqwycesTTo6mR/G', 'Registrar', 'Regular', 0, 0, '2026-12-02 13:41:19'),
(7, 'S1796274963294', 'Juan Dela Cruz', 'student1796274963294@school.edu', '$2y$10$Hv9ncD8N6WYkDG6u1.riweX471sEJBXPiqoLkxqyrz8zNnIXnTQbq', 'Student', 'Regular', 0, 0, '2026-12-03 05:16:04'),
(8, '2024-0009', 'Mari', 'marimail@example.com', '$2y$10$.8mKB0UcZRqXvPaqzpD1yOnT6waAp3P65z7rirqVI.xvLNF7KV7eq', 'Student', 'Regular', 0, 0, '2026-12-03 06:25:32');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `assessments`
--
ALTER TABLE `assessments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_student_term` (`student_id`,`term_id`),
  ADD KEY `term_id` (`term_id`);

--
-- Indexes for table `attendance`
--
ALTER TABLE `attendance`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `enrollment_id` (`enrollment_id`,`attendance_date`);

--
-- Indexes for table `document_requests`
--
ALTER TABLE `document_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `student_id` (`student_id`),
  ADD KEY `processed_by` (`processed_by`);

--
-- Indexes for table `enrollments`
--
ALTER TABLE `enrollments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `student_id` (`student_id`),
  ADD KEY `section_id` (`section_id`),
  ADD KEY `approved_by` (`approved_by`);

--
-- Indexes for table `grades`
--
ALTER TABLE `grades`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `enrollment_id` (`enrollment_id`),
  ADD KEY `encoded_by` (`encoded_by`);

--
-- Indexes for table `password_reset_requests`
--
ALTER TABLE `password_reset_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `email` (`email`);

--
-- Indexes for table `payments`
--
ALTER TABLE `payments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `gateway_ref` (`gateway_ref`),
  ADD UNIQUE KEY `or_number` (`or_number`),
  ADD KEY `assessment_id` (`assessment_id`);

--
-- Indexes for table `schedules`
--
ALTER TABLE `schedules`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `section_id` (`section_id`),
  ADD KEY `faculty_id` (`faculty_id`);

--
-- Indexes for table `sections`
--
ALTER TABLE `sections`
  ADD PRIMARY KEY (`id`),
  ADD KEY `term_id` (`term_id`);

--
-- Indexes for table `sessions`
--
ALTER TABLE `sessions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `terms`
--
ALTER TABLE `terms`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `school_id` (`school_id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `assessments`
--
ALTER TABLE `assessments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `attendance`
--
ALTER TABLE `attendance`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `document_requests`
--
ALTER TABLE `document_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `enrollments`
--
ALTER TABLE `enrollments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `grades`
--
ALTER TABLE `grades`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `password_reset_requests`
--
ALTER TABLE `password_reset_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `payments`
--
ALTER TABLE `payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `schedules`
--
ALTER TABLE `schedules`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `sections`
--
ALTER TABLE `sections`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `sessions`
--
ALTER TABLE `sessions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `terms`
--
ALTER TABLE `terms`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `assessments`
--
ALTER TABLE `assessments`
  ADD CONSTRAINT `assessments_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `assessments_ibfk_2` FOREIGN KEY (`term_id`) REFERENCES `terms` (`id`);

--
-- Constraints for table `attendance`
--
ALTER TABLE `attendance`
  ADD CONSTRAINT `attendance_ibfk_1` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`);

--
-- Constraints for table `document_requests`
--
ALTER TABLE `document_requests`
  ADD CONSTRAINT `document_requests_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `document_requests_ibfk_2` FOREIGN KEY (`processed_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `enrollments`
--
ALTER TABLE `enrollments`
  ADD CONSTRAINT `enrollments_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `enrollments_ibfk_2` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`),
  ADD CONSTRAINT `enrollments_ibfk_3` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `grades`
--
ALTER TABLE `grades`
  ADD CONSTRAINT `grades_ibfk_1` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`),
  ADD CONSTRAINT `grades_ibfk_2` FOREIGN KEY (`encoded_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `payments`
--
ALTER TABLE `payments`
  ADD CONSTRAINT `payments_ibfk_1` FOREIGN KEY (`assessment_id`) REFERENCES `assessments` (`id`);

--
-- Constraints for table `schedules`
--
ALTER TABLE `schedules`
  ADD CONSTRAINT `schedules_ibfk_1` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`),
  ADD CONSTRAINT `schedules_ibfk_2` FOREIGN KEY (`faculty_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `sections`
--
ALTER TABLE `sections`
  ADD CONSTRAINT `sections_ibfk_1` FOREIGN KEY (`term_id`) REFERENCES `terms` (`id`);

--
-- Constraints for table `sessions`
--
ALTER TABLE `sessions`
  ADD CONSTRAINT `sessions_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
