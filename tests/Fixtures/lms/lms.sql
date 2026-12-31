-- Synthetic LMS database for hosted CI. Every person here is invented.
--
-- The LMS belongs to another application, so its tables have no migrations in
-- this repo. Hosted CI loads this file into an empty, disposable MySQL service
-- so the tests that read the `lms` connection have something to read.
--
-- NEVER replace or extend this with rows from a real school's database, and
-- never load it into a real one. The CREATE TABLEs come first and have no
-- IF NOT EXISTS on purpose: against a real LMS the first one fails and nothing
-- is written.
--
-- Column types follow the real LMS; only the columns this app reads are here.
-- The tests rely on: 20 or more staff and users, staff in roles 1, 4 and 5,
-- staff outside those roles, and a student linked to a parent.

CREATE TABLE `users` (
  `id` int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `full_name` varchar(192) DEFAULT NULL,
  `username` varchar(192) DEFAULT NULL,
  `email` varchar(192) DEFAULT NULL,
  `password` varchar(100) DEFAULT NULL,
  `active_status` tinyint NOT NULL DEFAULT 1,
  `remember_token` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `school_id` int unsigned DEFAULT 1,
  `role_id` int unsigned DEFAULT NULL,
  `is_administrator` enum('yes','no') NOT NULL DEFAULT 'no',
  `is_registered` tinyint NOT NULL DEFAULT 0,
  `trial_ends_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `roles` (
  `id` int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `name` varchar(100) DEFAULT NULL,
  `type` varchar(191) NOT NULL DEFAULT 'System',
  `active_status` tinyint NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `school_id` int unsigned DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `sm_human_departments` (
  `id` int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `name` varchar(191) DEFAULT NULL,
  `active_status` tinyint NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `school_id` int unsigned DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `sm_designations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `title` varchar(255) DEFAULT NULL,
  `active_status` tinyint NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `school_id` int unsigned DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `sm_staffs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `staff_no` int DEFAULT NULL,
  `first_name` varchar(100) DEFAULT NULL,
  `last_name` varchar(100) DEFAULT NULL,
  `full_name` varchar(200) DEFAULT NULL,
  `date_of_birth` date DEFAULT NULL,
  `date_of_joining` date DEFAULT NULL,
  `email` varchar(50) DEFAULT NULL,
  `mobile` varchar(50) DEFAULT NULL,
  `active_status` tinyint NOT NULL DEFAULT 1,
  `show_public` tinyint NOT NULL DEFAULT 0,
  `driving_license_ex_date` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `designation_id` int unsigned DEFAULT 1,
  `department_id` int unsigned DEFAULT 1,
  `user_id` int unsigned DEFAULT 1,
  `role_id` int unsigned DEFAULT 1,
  `school_id` int unsigned DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `sm_parents` (
  `id` int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `fathers_name` varchar(200) DEFAULT NULL,
  `fathers_mobile` varchar(200) DEFAULT NULL,
  `mothers_name` varchar(200) DEFAULT NULL,
  `mothers_mobile` varchar(200) DEFAULT NULL,
  `guardians_name` varchar(200) DEFAULT NULL,
  `guardians_mobile` varchar(200) DEFAULT NULL,
  `guardians_email` varchar(200) DEFAULT NULL,
  `guardians_relation` varchar(30) DEFAULT NULL,
  `guardians_address` varchar(200) DEFAULT NULL,
  `is_guardian` int DEFAULT NULL,
  `active_status` tinyint NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `school_id` int unsigned DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `sm_students` (
  `id` int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `first_name` varchar(200) DEFAULT NULL,
  `last_name` varchar(200) DEFAULT NULL,
  `full_name` varchar(200) DEFAULT NULL,
  `date_of_birth` date DEFAULT NULL,
  `email` varchar(200) DEFAULT NULL,
  `admission_date` date DEFAULT NULL,
  `active_status` tinyint NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `parent_id` int unsigned DEFAULT NULL,
  `school_id` int unsigned NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `roles` (`id`, `name`, `created_at`, `updated_at`) VALUES
  (1, 'Super admin', '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (2, 'Student', '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (3, 'Parents', '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (4, 'Teacher', '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (5, 'Admin', '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (6, 'Accountant', '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (7, 'Receptionist', '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (8, 'Librarian', '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (9, 'Driver', '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (10, 'Operations Manager', '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (11, 'Branch Manager', '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (12, 'Supervisor', '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (13, 'Accounts/Finance Officer', '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (14, 'Admin Officer', '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (15, 'Human Resources Officer', '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (16, 'Marketing', '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (17, 'Sales', '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (18, 'QMS Coordinator', '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (19, 'Registrar', '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (20, 'Cashier', '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (21, 'Maintenance', '2026-01-05 08:00:00', '2026-01-05 08:00:00');

INSERT INTO `sm_human_departments` (`id`, `name`, `created_at`, `updated_at`) VALUES
  (1, 'Teaching', '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (2, 'Administration', '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (3, 'Finance', '2026-01-05 08:00:00', '2026-01-05 08:00:00');

INSERT INTO `sm_designations` (`id`, `title`, `created_at`, `updated_at`) VALUES
  (1, 'Teacher', '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (2, 'Officer', '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (3, 'Manager', '2026-01-05 08:00:00', '2026-01-05 08:00:00');

-- The password is not a valid hash, so none of these accounts can sign in.
INSERT INTO `users` (`id`, `full_name`, `username`, `email`, `password`, `role_id`, `created_at`, `updated_at`) VALUES
  (1, 'Ana Example', 'ana.example@example.test', 'ana.example@example.test', 'not-a-valid-hash', 1, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (2, 'Ben Fixture', 'ben.fixture@example.test', 'ben.fixture@example.test', 'not-a-valid-hash', 5, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (3, 'Carla Testcase', 'carla.testcase@example.test', 'carla.testcase@example.test', 'not-a-valid-hash', 5, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (4, 'Dino Sample', 'dino.sample@example.test', 'dino.sample@example.test', 'not-a-valid-hash', 4, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (5, 'Elena Example', 'elena.example@example.test', 'elena.example@example.test', 'not-a-valid-hash', 4, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (6, 'Felix Fixture', 'felix.fixture@example.test', 'felix.fixture@example.test', 'not-a-valid-hash', 4, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (7, 'Gina Testcase', 'gina.testcase@example.test', 'gina.testcase@example.test', 'not-a-valid-hash', 4, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (8, 'Hugo Sample', 'hugo.sample@example.test', 'hugo.sample@example.test', 'not-a-valid-hash', 4, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (9, 'Iris Example', 'iris.example@example.test', 'iris.example@example.test', 'not-a-valid-hash', 4, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (10, 'Jomar Fixture', 'jomar.fixture@example.test', 'jomar.fixture@example.test', 'not-a-valid-hash', 4, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (11, 'Karen Testcase', 'karen.testcase@example.test', 'karen.testcase@example.test', 'not-a-valid-hash', 4, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (12, 'Leo Sample', 'leo.sample@example.test', 'leo.sample@example.test', 'not-a-valid-hash', 4, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (13, 'Mira Example', 'mira.example@example.test', 'mira.example@example.test', 'not-a-valid-hash', 4, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (14, 'Nico Fixture', 'nico.fixture@example.test', 'nico.fixture@example.test', 'not-a-valid-hash', 4, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (15, 'Olive Testcase', 'olive.testcase@example.test', 'olive.testcase@example.test', 'not-a-valid-hash', 4, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (16, 'Paolo Sample', 'paolo.sample@example.test', 'paolo.sample@example.test', 'not-a-valid-hash', 4, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (17, 'Queenie Example', 'queenie.example@example.test', 'queenie.example@example.test', 'not-a-valid-hash', 6, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (18, 'Ramon Fixture', 'ramon.fixture@example.test', 'ramon.fixture@example.test', 'not-a-valid-hash', 7, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (19, 'Sofia Testcase', 'sofia.testcase@example.test', 'sofia.testcase@example.test', 'not-a-valid-hash', 8, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (20, 'Tomas Sample', 'tomas.sample@example.test', 'tomas.sample@example.test', 'not-a-valid-hash', 9, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (21, 'Una Example', 'una.example@example.test', 'una.example@example.test', 'not-a-valid-hash', 13, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (22, 'Victor Fixture', 'victor.fixture@example.test', 'victor.fixture@example.test', 'not-a-valid-hash', 15, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (23, 'Wena Testcase', 'wena.testcase@example.test', 'wena.testcase@example.test', 'not-a-valid-hash', 19, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (24, 'Xavier Sample', 'xavier.sample@example.test', 'xavier.sample@example.test', 'not-a-valid-hash', 20, '2026-01-05 08:00:00', '2026-01-05 08:00:00');

INSERT INTO `sm_staffs` (`id`, `staff_no`, `first_name`, `last_name`, `full_name`, `date_of_joining`, `email`, `designation_id`, `department_id`, `user_id`, `role_id`, `created_at`, `updated_at`) VALUES
  (1, 1001, 'Ana', 'Example', 'Ana Example', '2024-06-03', 'ana.example@example.test', 3, 2, 1, 1, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (2, 1002, 'Ben', 'Fixture', 'Ben Fixture', '2024-06-03', 'ben.fixture@example.test', 2, 2, 2, 5, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (3, 1003, 'Carla', 'Testcase', 'Carla Testcase', '2024-06-03', 'carla.testcase@example.test', 2, 2, 3, 5, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (4, 1004, 'Dino', 'Sample', 'Dino Sample', '2024-06-03', 'dino.sample@example.test', 1, 1, 4, 4, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (5, 1005, 'Elena', 'Example', 'Elena Example', '2024-06-03', 'elena.example@example.test', 1, 1, 5, 4, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (6, 1006, 'Felix', 'Fixture', 'Felix Fixture', '2024-06-03', 'felix.fixture@example.test', 1, 1, 6, 4, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (7, 1007, 'Gina', 'Testcase', 'Gina Testcase', '2024-06-03', 'gina.testcase@example.test', 1, 1, 7, 4, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (8, 1008, 'Hugo', 'Sample', 'Hugo Sample', '2024-06-03', 'hugo.sample@example.test', 1, 1, 8, 4, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (9, 1009, 'Iris', 'Example', 'Iris Example', '2024-06-03', 'iris.example@example.test', 1, 1, 9, 4, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (10, 1010, 'Jomar', 'Fixture', 'Jomar Fixture', '2024-06-03', 'jomar.fixture@example.test', 1, 1, 10, 4, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (11, 1011, 'Karen', 'Testcase', 'Karen Testcase', '2024-06-03', 'karen.testcase@example.test', 1, 1, 11, 4, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (12, 1012, 'Leo', 'Sample', 'Leo Sample', '2024-06-03', 'leo.sample@example.test', 1, 1, 12, 4, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (13, 1013, 'Mira', 'Example', 'Mira Example', '2024-06-03', 'mira.example@example.test', 1, 1, 13, 4, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (14, 1014, 'Nico', 'Fixture', 'Nico Fixture', '2024-06-03', 'nico.fixture@example.test', 1, 1, 14, 4, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (15, 1015, 'Olive', 'Testcase', 'Olive Testcase', '2024-06-03', 'olive.testcase@example.test', 1, 1, 15, 4, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (16, 1016, 'Paolo', 'Sample', 'Paolo Sample', '2024-06-03', 'paolo.sample@example.test', 1, 1, 16, 4, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (17, 1017, 'Queenie', 'Example', 'Queenie Example', '2024-06-03', 'queenie.example@example.test', 2, 3, 17, 6, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (18, 1018, 'Ramon', 'Fixture', 'Ramon Fixture', '2024-06-03', 'ramon.fixture@example.test', 2, 2, 18, 7, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (19, 1019, 'Sofia', 'Testcase', 'Sofia Testcase', '2024-06-03', 'sofia.testcase@example.test', 2, 2, 19, 8, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (20, 1020, 'Tomas', 'Sample', 'Tomas Sample', '2024-06-03', 'tomas.sample@example.test', 2, 2, 20, 9, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (21, 1021, 'Una', 'Example', 'Una Example', '2024-06-03', 'una.example@example.test', 2, 3, 21, 13, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (22, 1022, 'Victor', 'Fixture', 'Victor Fixture', '2024-06-03', 'victor.fixture@example.test', 2, 2, 22, 15, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (23, 1023, 'Wena', 'Testcase', 'Wena Testcase', '2024-06-03', 'wena.testcase@example.test', 2, 2, 23, 19, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (24, 1024, 'Xavier', 'Sample', 'Xavier Sample', '2024-06-03', 'xavier.sample@example.test', 2, 3, 24, 20, '2026-01-05 08:00:00', '2026-01-05 08:00:00');

INSERT INTO `sm_parents` (`id`, `guardians_name`, `guardians_email`, `guardians_relation`, `is_guardian`, `created_at`, `updated_at`) VALUES
  (1, 'Pat Placeholder', 'pat.placeholder@example.test', 'Mother', 1, '2026-01-05 08:00:00', '2026-01-05 08:00:00');

-- Two children, one payer: the case the parent import exists to handle.
INSERT INTO `sm_students` (`id`, `first_name`, `last_name`, `full_name`, `parent_id`, `created_at`, `updated_at`) VALUES
  (1, 'Yara', 'Placeholder', 'Yara Placeholder', 1, '2026-01-05 08:00:00', '2026-01-05 08:00:00'),
  (2, 'Zac', 'Placeholder', 'Zac Placeholder', 1, '2026-01-05 08:00:00', '2026-01-05 08:00:00');
