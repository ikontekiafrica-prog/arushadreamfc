-- ============================================================================
-- Arusha Dream Football Centre - MySQL Database Schema & Initial Seed Data
-- Database: arushadreamfc | Engine: InnoDB | Charset: utf8mb4_unicode_ci
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `arushadreamfc`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `arushadreamfc`;

-- 1. Admin Users
CREATE TABLE IF NOT EXISTS `admin_users` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `username` VARCHAR(60) NOT NULL UNIQUE,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(160) NOT NULL UNIQUE,
  `role` ENUM('super_admin', 'editor', 'coach') NOT NULL DEFAULT 'super_admin',
  `password_hash` VARCHAR(255) NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `last_login` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Applicant Accounts (Email + Password Login for Free Player Enrollment)
CREATE TABLE IF NOT EXISTS `applicant_accounts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `full_name` VARCHAR(140) NOT NULL,
  `email` VARCHAR(160) NOT NULL UNIQUE,
  `phone` VARCHAR(60) DEFAULT '',
  `password_hash` VARCHAR(255) NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `last_login` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. News & Announcements
CREATE TABLE IF NOT EXISTS `news_articles` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(220) NOT NULL,
  `slug` VARCHAR(240) NOT NULL UNIQUE,
  `category` VARCHAR(80) NOT NULL DEFAULT 'Centre Update',
  `summary` TEXT NOT NULL,
  `content` LONGTEXT NOT NULL,
  `image_url` VARCHAR(255) DEFAULT 'images/client/stadium-coaches-lineup.jpg',
  `published_date` DATE NOT NULL,
  `is_published` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Individual Key Players & Highlight Videos
CREATE TABLE IF NOT EXISTS `players` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `full_name` VARCHAR(140) NOT NULL,
  `jersey_number` VARCHAR(16) DEFAULT '',
  `category` ENUM('u20', 'u5-15', 'women') NOT NULL DEFAULT 'u20',
  `position` VARCHAR(100) NOT NULL,
  `preferred_foot` VARCHAR(40) DEFAULT 'Right',
  `strengths` VARCHAR(255) DEFAULT '',
  `bio` TEXT NULL,
  `photo_url` VARCHAR(255) DEFAULT 'images/client/player-star-green.jpg',
  `video_url` VARCHAR(255) DEFAULT '',
  `is_featured` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Friendly Matches & Fixture Calendar (drives Next Match Fixture automatically)
CREATE TABLE IF NOT EXISTS `matches` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(180) NOT NULL,
  `home_team` VARCHAR(120) NOT NULL DEFAULT 'Arusha Dream FC',
  `opponent` VARCHAR(140) NOT NULL,
  `home_crest` VARCHAR(255) DEFAULT 'images/client/logo-official.png',
  `opponent_crest` VARCHAR(255) DEFAULT 'images/client/opponent-crest.svg',
  `match_date` DATETIME NOT NULL,
  `venue` VARCHAR(160) NOT NULL DEFAULT 'Aga Khan Ground, Arusha',
  `category` VARCHAR(80) NOT NULL DEFAULT 'Adults / Senior Squad',
  `score` VARCHAR(30) DEFAULT '',
  `status` ENUM('upcoming', 'completed', 'cancelled') NOT NULL DEFAULT 'upcoming',
  `caption` TEXT NULL,
  `image_url` VARCHAR(255) DEFAULT 'images/client/friendly-geita-gold-agakhan.jpg',
  `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Adults League Standings (Replaces Youth League)
CREATE TABLE IF NOT EXISTS `adults_league_standings` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `team_name` VARCHAR(140) NOT NULL,
  `crest_url` VARCHAR(255) DEFAULT 'images/client/opponent-crest.svg',
  `played` INT UNSIGNED NOT NULL DEFAULT 0,
  `won` INT UNSIGNED NOT NULL DEFAULT 0,
  `drawn` INT UNSIGNED NOT NULL DEFAULT 0,
  `lost` INT UNSIGNED NOT NULL DEFAULT 0,
  `goals_for` INT UNSIGNED NOT NULL DEFAULT 0,
  `goals_against` INT UNSIGNED NOT NULL DEFAULT 0,
  `points` INT UNSIGNED NOT NULL DEFAULT 0,
  `is_adfc` TINYINT(1) NOT NULL DEFAULT 0,
  `sort_order` INT NOT NULL DEFAULT 0,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Photo Gallery
CREATE TABLE IF NOT EXISTS `gallery_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(180) NOT NULL,
  `description` VARCHAR(255) DEFAULT '',
  `category` ENUM('cat-grassroots', 'cat-youth', 'cat-elite', 'cat-womens', 'cat-community') NOT NULL DEFAULT 'cat-elite',
  `badge_label` VARCHAR(60) DEFAULT 'Academy',
  `image_url` VARCHAR(255) NOT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_visible` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Official Sponsors & Partners
CREATE TABLE IF NOT EXISTS `sponsors` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(160) NOT NULL,
  `tier` VARCHAR(80) NOT NULL DEFAULT 'Official Partner',
  `description` TEXT NULL,
  `contribution_summary` TEXT NULL,
  `logo_url` VARCHAR(255) DEFAULT 'images/client/sponsorship-group.jpg',
  `website_url` VARCHAR(255) DEFAULT '',
  `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Tools, Equipment & Uniforms
CREATE TABLE IF NOT EXISTS `equipment_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(160) NOT NULL,
  `status` ENUM('owned', 'required', 'uniform') NOT NULL DEFAULT 'owned',
  `quantity_label` VARCHAR(100) NOT NULL DEFAULT '',
  `description` TEXT NULL,
  `image_url` VARCHAR(255) DEFAULT 'images/client/gear-match-football.jpg',
  `priority` ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'medium',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Leadership, Technical Bench, Coaches & Volunteers
CREATE TABLE IF NOT EXISTS `team_staff` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `full_name` VARCHAR(140) NOT NULL,
  `role_title` VARCHAR(140) NOT NULL,
  `section` ENUM('leadership', 'technical_bench', 'coaches', 'volunteers') NOT NULL DEFAULT 'leadership',
  `bio` TEXT NULL,
  `phone` VARCHAR(60) DEFAULT '',
  `photo_url` VARCHAR(255) DEFAULT 'images/client/ceo-matokeo-owden.jpg',
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Authenticated Player Applications + Generated PDF stored in MySQL
CREATE TABLE IF NOT EXISTS `player_registrations` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `applicant_id` INT UNSIGNED NULL,
  `application_ref` VARCHAR(40) NULL UNIQUE,
  `player_name` VARCHAR(140) NOT NULL,
  `dob_or_age` VARCHAR(80) NOT NULL,
  `gender` VARCHAR(20) NOT NULL,
  `nationality` VARCHAR(80) DEFAULT 'Tanzanian',
  `age_category` VARCHAR(120) NOT NULL,
  `preferred_position` VARCHAR(80) DEFAULT 'Any / Still Exploring',
  `preferred_foot` VARCHAR(30) DEFAULT 'Right',
  `previous_club` VARCHAR(140) DEFAULT 'None',
  `jersey_size` VARCHAR(20) DEFAULT '',
  `boot_size` VARCHAR(20) DEFAULT '',
  `school_grade` VARCHAR(160) NOT NULL,
  `academic_notes` VARCHAR(255) DEFAULT '',
  `parent_name` VARCHAR(140) NOT NULL,
  `parent_relationship` VARCHAR(60) DEFAULT 'Parent / Guardian',
  `parent_phone` VARCHAR(60) NOT NULL,
  `parent_email` VARCHAR(160) DEFAULT '',
  `emergency_contact_name` VARCHAR(140) DEFAULT '',
  `emergency_contact_phone` VARCHAR(60) DEFAULT '',
  `location` VARCHAR(180) NOT NULL,
  `medical_notes` TEXT NULL,
  `passport_photo_url` VARCHAR(255) DEFAULT '',
  `declaration_accepted` TINYINT(1) NOT NULL DEFAULT 1,
  `pdf_filename` VARCHAR(160) DEFAULT '',
  `pdf_path` VARCHAR(255) DEFAULT '',
  `pdf_blob` LONGBLOB NULL,
  `admin_notes` TEXT NULL,
  `status` ENUM('new', 'contacted', 'enrolled', 'archived') NOT NULL DEFAULT 'new',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_applicant_id` (`applicant_id`),
  CONSTRAINT `fk_reg_applicant` FOREIGN KEY (`applicant_id`) REFERENCES `applicant_accounts`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Sponsorship / Donation Pledges (from sponsors.html)
CREATE TABLE IF NOT EXISTS `sponsor_pledges` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `sponsor_name` VARCHAR(160) NOT NULL,
  `email` VARCHAR(160) DEFAULT '',
  `phone` VARCHAR(60) DEFAULT '',
  `tier` VARCHAR(120) NOT NULL DEFAULT 'General Support',
  `message` TEXT NULL,
  `status` ENUM('new', 'contacted', 'confirmed', 'archived') NOT NULL DEFAULT 'new',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. Contact Messages (from contact.html)
CREATE TABLE IF NOT EXISTS `contact_messages` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(140) NOT NULL,
  `email` VARCHAR(160) NOT NULL,
  `phone` VARCHAR(60) DEFAULT '',
  `location_org` VARCHAR(180) DEFAULT '',
  `message` TEXT NOT NULL,
  `status` ENUM('unread', 'read', 'replied', 'archived') NOT NULL DEFAULT 'unread',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. Dynamic Site Settings
CREATE TABLE IF NOT EXISTS `site_settings` (
  `setting_key` VARCHAR(80) PRIMARY KEY,
  `setting_value` TEXT NOT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- INITIAL SEED DATA (idempotent via INSERT IGNORE)
-- ============================================================================

INSERT IGNORE INTO `site_settings` (`setting_key`, `setting_value`) VALUES
  ('site_title', 'Arusha Dream Football Centre'),
  ('site_motto', 'Dream • Develop • Believe • Achieve'),
  ('enrolled_players_count', '65+'),
  ('age_categories_count', '7'),
  ('primary_phone', '+255 752 553 876'),
  ('secondary_phone', '+255 655 424 590'),
  ('whatsapp_number', '255752553876'),
  ('primary_email', 'info@arushadreamfc.com'),
  ('address', 'Plot No. 36/37DD, Kware Street, Elerai Ward, Sakina Area, P.O. Box 16622, Arusha, Tanzania'),
  ('adults_league_name', 'Arusha Regional Adults League');

INSERT IGNORE INTO `news_articles` (`id`, `title`, `slug`, `category`, `summary`, `content`, `image_url`, `published_date`, `is_published`) VALUES
  (1, 'Arusha Dream FC Reaches Over 65 Enrolled Young Players', 'adfc-reaches-over-65-players', 'Milestone', 'With 35 children aged 5-15 and 30 players aged 17-20 actively training, the Centre is making structured football coaching accessible to all youth across Arusha.', 'Arusha Dream Football Centre has surpassed 65 actively enrolled young footballers from Arusha, Kilimanjaro, Manyara, and Dodoma.\n\nEvery training session, ball, jersey, and pair of boots is provided 100% free of charge with zero joining or kit fees.\n\nOur structured sessions run after school hours and on Saturday mornings so education and football walk hand-in-hand.', 'images/client/stadium-coaches-lineup.jpg', '2026-10-15', 1),
  (2, 'Girls'' and Women''s Football Programme Launches Grassroots Training', 'girls-womens-football-programme', 'Women''s Football', 'Creating safe, inclusive opportunities for female footballers to train with professional gear, build self-confidence, and prepare for competitive matches.', 'Our Girls'' and Women''s Football Programme empowers young female athletes across Northern Tanzania with structured sessions, uniforms, and weekend friendlies.\n\nLed by our dedicated technical bench and safeguarding desk, the programme builds confidence, teamwork, and pathways into regional competitions.', 'images/client/women-team-with-manager.jpg', '2026-10-12', 1),
  (3, '100% Free Charity Model: Removing Economic Obstacles in Sports', 'free-charity-model-removing-obstacles', 'Charity Model', 'No joining fees, kit fees, or monthly contributions. We ensure every passionate child can play, learn, and grow regardless of financial background.', 'Backed by generous sponsors including Tribute Tanzania Limited, Arusha Dream Football Centre guarantees zero fees for families so talent is never blocked by financial hardship.\n\nSupporters help supply match footballs, studded boots, training bibs, hurdles, and pitch hiring support.', 'images/client/sponsorship-handover.jpg', '2026-10-08', 1),
  (4, 'Football Meets Education: Academic Mentorship for Every Player', 'football-meets-education-mentorship', 'Education', 'At Arusha Dream FC, school commitment and personal discipline are integrated with training drills to develop responsible, educated future leaders.', 'All training sessions run after school hours and on Saturday mornings so every player stays committed to academic excellence alongside athletic development.\n\nWe teach Discipline, Education, Hard Work, Respect, Commitment, and Teamwork both on and off the pitch.', 'images/client/squad-yellow-training.jpg', '2026-10-04', 1);

INSERT IGNORE INTO `players` (`id`, `full_name`, `jersey_number`, `category`, `position`, `preferred_foot`, `strengths`, `bio`, `photo_url`, `video_url`, `is_featured`) VALUES
  (1, 'U20 Central Midfielder (Box-to-Box)', '17', 'u20', 'Midfield', 'Right', 'Vision, Long Passing, Pressing', 'High-engine midfielder controlling tempo, breaking pressing lines, and initiating transitions during regional friendlies and Aga Khan Ground fixtures.', 'images/client/match-live-action.jpg', '', 1),
  (2, 'U20 Striker (Clinical Finisher)', '9', 'u20', 'Forward', 'Both / Right', 'Pace, Finishing, Hold-Up Play', 'Explosive forward with sharp movement off the shoulder, aerial presence, and composure inside the penalty box against senior club opposition.', 'images/client/squad-blue-u17.jpg', '', 1),
  (3, 'U15 Attacking Playmaker', '10', 'u5-15', 'Attacking Midfield', 'Right', '1v1 Dribbling, Ball Mastery, Creativity', 'Creative ball-master featured at Sheikh Amri Abeid Memorial Stadium. Excels in tight-space dribbling, through-balls, and set-piece delivery.', 'images/client/player-star-green.jpg', '', 1),
  (4, 'Women''s Squad Captain & Playmaker', '8', 'women', 'Midfield', 'Right', 'Leadership, Passing, Stamina', 'Leading by example on and off the pitch, inspiring girls across Elerai, Sakina, and Northern Tanzania through disciplined match performance.', 'images/client/women-team-official.jpg', '', 1);

INSERT IGNORE INTO `matches` (`id`, `title`, `home_team`, `opponent`, `home_crest`, `opponent_crest`, `match_date`, `venue`, `category`, `score`, `status`, `caption`, `image_url`, `is_featured`) VALUES
  (1, 'Geita Gold FC vs. Arusha Dream Football Centre', 'Arusha Dream FC', 'Geita Gold FC', 'images/client/logo-official.png', 'images/client/opponent-crest.svg', '2026-10-18 16:00:00', 'Aga Khan Ground, Arusha', 'Adults / Senior Friendly', 'Friendly', 'completed', 'Assistant Coach Paul Nonga and Head Coach Zuberi Katwila of Geita Gold FC alongside Eng. Matokeo Owden at Aga Khan Ground, Arusha.', 'images/client/friendly-geita-gold-agakhan.jpg', 1),
  (2, 'ADFC Senior vs Sakina Stars FC', 'Arusha Dream FC', 'Sakina Stars FC', 'images/client/logo-official.png', 'images/client/opponent-crest.svg', '2026-11-28 16:00:00', 'Aga Khan Ground, Arusha', 'Adults League', '', 'upcoming', 'Adults League weekend matchday fixture at Aga Khan Ground.', 'images/client/match-live-action.jpg', 1),
  (3, 'ADFC U20 vs Meru United', 'ADFC U20', 'Meru United', 'images/client/logo-official.png', 'images/client/opponent-crest.svg', '2026-12-05 16:00:00', 'Sakina Ground, Arusha', 'Under-20 Friendly', '', 'upcoming', 'Weekend competitive development fixture in Arusha.', 'images/client/stadium-coaches-lineup.jpg', 0),
  (4, 'ADFC Women vs Northern Queens', 'ADFC Women', 'Northern Queens', 'images/client/logo-official.png', 'images/client/opponent-crest.svg', '2026-12-12 15:30:00', 'Sheikh Amri Abeid Stadium', 'Women''s Friendly', '', 'upcoming', 'Girls & Women''s friendly fixture showcasing female football in Northern Tanzania.', 'images/client/women-team-lineup.jpg', 0),
  (5, 'ADFC Senior vs Elerai United', 'Arusha Dream FC', 'Elerai United', 'images/client/logo-official.png', 'images/client/opponent-crest.svg', '2026-12-19 16:00:00', 'Aga Khan Ground, Arusha', 'Adults League', '', 'upcoming', 'Adults League fixture between neighborhood rivals.', 'images/client/match-live-action.jpg', 0);

INSERT IGNORE INTO `adults_league_standings` (`id`, `team_name`, `crest_url`, `played`, `won`, `drawn`, `lost`, `goals_for`, `goals_against`, `points`, `is_adfc`, `sort_order`) VALUES
  (1, 'Arusha Dream FC', 'images/client/logo-official.png', 10, 8, 2, 0, 24, 7, 26, 1, 1),
  (2, 'Sakina Stars FC', 'images/client/opponent-crest.svg', 10, 7, 1, 2, 19, 10, 22, 0, 2),
  (3, 'Elerai United', 'images/client/opponent-crest.svg', 10, 6, 1, 3, 17, 12, 19, 0, 3),
  (4, 'Meru Rangers FC', 'images/client/opponent-crest.svg', 10, 5, 1, 4, 15, 14, 16, 0, 4),
  (5, 'Kware City FC', 'images/client/opponent-crest.svg', 10, 3, 2, 5, 11, 16, 11, 0, 5);

INSERT IGNORE INTO `gallery_items` (`id`, `title`, `description`, `category`, `badge_label`, `image_url`, `sort_order`, `is_visible`) VALUES
  (1, '65+ Players Stadium Lineup', 'Sheikh Amri Abeid Memorial Stadium', 'cat-elite', 'Full Academy', 'images/client/stadium-full-academy.jpg', 1, 1),
  (2, 'U8 Grassroots Training Group', 'Foundation coordination, fun, and football fundamentals', 'cat-grassroots', 'Grassroots U6-U8', 'images/client/squad-orange-u8-ground.jpg', 2, 1),
  (3, 'Official Women''s Squad', 'Empowering young female athletes through structured coaching', 'cat-womens', 'Women''s Football', 'images/client/women-team-official.jpg', 3, 1),
  (4, 'U17 Elite Squad Presentation', 'Tactical discipline and competitive performance', 'cat-elite', 'Elite U16-U17', 'images/client/squad-blue-u17.jpg', 4, 1),
  (5, 'U12 Junior Academy Squad', 'Technique development and small-sided games', 'cat-youth', 'Junior U12-U13', 'images/client/squad-yellow-u12-ground.jpg', 5, 1),
  (6, '100% Free Kit Distribution', 'Eliminating financial barriers so every child can play', 'cat-community', 'Charity & Welfare', 'images/client/sponsorship-kit-presentation.jpg', 6, 1),
  (7, 'Competitive Tournament Match', 'Applying match strategy and speed against regional clubs', 'cat-elite', 'Match Action', 'images/client/match-live-action.jpg', 7, 1),
  (8, 'Speed & Agility Session', 'Physical conditioning, fast footwork, and reaction drills', 'cat-youth', 'Tactical Training', 'images/client/academy-drill-speed.jpg', 8, 1),
  (9, 'Grassroots Orange Group', 'Instilling sportsmanship, teamwork, and love for the sport', 'cat-grassroots', 'Grassroots', 'images/client/squad-orange-grassroots.jpg', 9, 1);

INSERT IGNORE INTO `sponsors` (`id`, `name`, `tier`, `description`, `contribution_summary`, `logo_url`, `website_url`, `is_featured`, `is_active`) VALUES
  (1, 'Tribute Tanzania Limited', 'Official Headline Sponsor', 'Primary corporate sponsor whose generosity has equipped our 65+ players across Arusha, Kilimanjaro, Manyara, and Dodoma.', '90+ Footballs, 70+ Pairs Playing Shoes, 70+ Training Shoes, 9 Uniform Sets, 120 Training Bibs, 45+ Hurdles, 21 Mannequins, 8 Agility Ladders, Cones & Corner Flags.', 'images/client/sponsorship-group.jpg', '', 1, 1);

INSERT IGNORE INTO `equipment_items` (`id`, `name`, `status`, `quantity_label`, `description`, `image_url`, `priority`) VALUES
  (1, 'Match & Training Footballs', 'owned', '90+ Footballs', 'Donated to date by Tribute Tanzania Limited, serving U6-U15 and U17-U20 squads daily.', 'images/client/gear-match-football.jpg', 'medium'),
  (2, 'Playing & Training Shoes (Boots)', 'owned', '70+ Pairs', 'Studded playing shoes and training boots provided free to children so no child plays barefoot.', 'images/client/gear-football-boots.jpg', 'medium'),
  (3, 'Veo Sports Analysis Camera', 'required', '1 Unit Needed', 'AI sports camera for recording player highlight reels and tactical scouting videos.', 'images/client/match-live-action.jpg', 'high'),
  (4, 'FORZA Portable Mini Goals', 'required', '4 Units Needed', 'Portable small-sided goals for U6-U15 technical drills and festival games.', 'images/client/training-drills-cones.jpg', 'high');

INSERT IGNORE INTO `team_staff` (`id`, `full_name`, `role_title`, `section`, `bio`, `phone`, `photo_url`, `sort_order`, `is_active`) VALUES
  (1, 'Dennis Zacharia Shemtoi', 'President / Club President & Coach', 'leadership', 'Leading club governance, strategic partnerships, community outreach, and youth coaching across Arusha and Northern Tanzania.', '+255 655 424 590', 'images/client/president-dennis-shemtoi.jpg', 1, 1),
  (2, 'Eng. Matokeo Owden', 'Chief Executive Officer (CEO) & Team Manager', 'leadership', 'Overseeing executive management, sponsorship mobilization, player welfare, friendly fixtures, and coaching coordination.', '+255 752 553 876', 'images/client/ceo-matokeo-owden.jpg', 2, 1),
  (3, 'Fikiri Elias Mahiza', 'Technical Director', 'leadership', 'Directing the Centre''s football philosophy, age-group curriculum, tactical progression, and talent identification pathways (U5-U20).', '', 'images/client/director-fikiri-elias-mahiza.jpg', 3, 1);
