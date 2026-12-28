-- phpMyAdmin SQL Dump
-- version 4.9.7
-- https://www.phpmyadmin.net/
--
-- Host: localhost
-- Generation Time: Oct 22, 2023 at 06:57 PM
-- Server version: 10.3.29-MariaDB
-- PHP Version: 7.4.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET AUTOCOMMIT = 0;
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `workshop-inventory-1`
--

-- --------------------------------------------------------

--
-- Table structure for table `categories_items`
--

CREATE TABLE IF NOT EXISTS `categories_items` (
  `cat_id` int(11) NOT NULL,
  `item_id` int(11) NOT NULL,
  UNIQUE KEY `uniq_cat_item` (`cat_id`,`item_id`),
  KEY `cat_id` (`cat_id`),
  KEY `item_id` (`item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `inv_attributes`
--
-- Attributes items can be given a value for, eg Thread Size. Filterable ones
-- are offered as filters on the listings, numeric ones as a range. attr_project:
-- 0 not on projects, 1 shown on assemblies, 2 shown and totalled (numeric only).
-- attr_format names a file in inc/formats/ that shows and reads its numbers.
--

CREATE TABLE IF NOT EXISTS `inv_attributes` (
  `attr_id` int(11) NOT NULL AUTO_INCREMENT,
  `attr_name` varchar(191) NOT NULL,
  `attr_filterable` tinyint(1) NOT NULL DEFAULT 0,
  `attr_numeric` tinyint(1) NOT NULL DEFAULT 0,
  `attr_project` tinyint(1) NOT NULL DEFAULT 0,
  `attr_unit` varchar(20) DEFAULT NULL,
  `attr_format` varchar(40) DEFAULT NULL,
  PRIMARY KEY (`attr_id`),
  UNIQUE KEY `uq_attr_name` (`attr_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `inv_item_attributes`
--

CREATE TABLE IF NOT EXISTS `inv_item_attributes` (
  `item_id` int(11) NOT NULL,
  `attr_id` int(11) NOT NULL,
  `attr_value` varchar(191) NOT NULL,
  PRIMARY KEY (`item_id`,`attr_id`),
  KEY `idx_attr_value` (`attr_id`,`attr_value`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `inv_brands`
--

CREATE TABLE IF NOT EXISTS `inv_brands` (
  `brand_id` int(11) NOT NULL AUTO_INCREMENT,
  `brand_name` varchar(191) NOT NULL,
  PRIMARY KEY (`brand_id`),
  UNIQUE KEY `uq_brand_name` (`brand_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `inv_categories`
--

CREATE TABLE IF NOT EXISTS `inv_categories` (
  `cat_id` int(11) NOT NULL AUTO_INCREMENT,
  `cat_name` varchar(191) NOT NULL,
  `cat_slug` text NOT NULL,
  `cat_type` enum('part','tool') NOT NULL DEFAULT 'part',
  PRIMARY KEY (`cat_id`),
  UNIQUE KEY `uq_cat_name` (`cat_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `inv_tool_loans`
--
-- One row per loan; a tool is out while it has a row with loan_in_at NULL.
--

CREATE TABLE IF NOT EXISTS `inv_tool_loans` (
  `loan_id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `loan_item_id` int(11) NOT NULL,
  `loan_to` varchar(255) NOT NULL,
  `loan_due_at` date DEFAULT NULL,
  `loan_out_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `loan_in_at` datetime DEFAULT NULL,
  `loan_notes` text DEFAULT NULL,
  PRIMARY KEY (`loan_id`),
  KEY `idx_loan_item` (`loan_item_id`),
  KEY `idx_loan_open` (`loan_item_id`,`loan_in_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


--
-- Table structure for table `inv_item_files`
--
-- Documents attached to an item. The item's own photo is inv_items.item_image.
-- file_stored_name is the name on disk under assets/uploads/files/;
-- file_name is the original upload name.
--

CREATE TABLE IF NOT EXISTS `inv_item_files` (
  `file_id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `file_item_id` int(11) NOT NULL,
  `file_stored_name` varchar(255) NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `file_description` varchar(255) DEFAULT NULL,
  `file_size` int(11) UNSIGNED NOT NULL DEFAULT 0,
  `file_uploaded_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`file_id`),
  KEY `idx_file_item` (`file_item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `inv_items`
--

CREATE TABLE IF NOT EXISTS `inv_items` (
  `item_id` int(11) NOT NULL AUTO_INCREMENT,
  `item_loc_id` int(11) NOT NULL,
  `item_brand_id` int(11) NOT NULL,
  `item_sup_id` int(11) DEFAULT NULL,
  `item_status` int(11) NOT NULL,
  `item_name` text NOT NULL,
  `item_part_no` text DEFAULT NULL,
  `item_colour` varchar(50) DEFAULT NULL,
  `item_product_url` varchar(255) DEFAULT NULL,
  `item_quantity` int(11) NOT NULL DEFAULT 1,
  `item_min_quantity` int(11) NOT NULL DEFAULT 0,
  `item_measurement_unit` int(11) NOT NULL DEFAULT 8,
  `item_notes` text DEFAULT NULL,
  `item_image` varchar(255) DEFAULT NULL,
  `item_created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `item_updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`item_id`),
  KEY `item_loc_id` (`item_loc_id`),
  KEY `item_brand_id` (`item_brand_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `inv_locations`
--
-- Locations nest one level deep: loc_parent_id never names a child location.
--

CREATE TABLE IF NOT EXISTS `inv_locations` (
  `loc_id` int(11) NOT NULL AUTO_INCREMENT,
  `loc_name` varchar(191) NOT NULL,
  `loc_parent_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`loc_id`),
  UNIQUE KEY `uq_loc_name` (`loc_name`,`loc_parent_id`),
  KEY `idx_loc_parent` (`loc_parent_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `inv_measurement_units`
--

CREATE TABLE IF NOT EXISTS `inv_measurement_units` (
  `unit_id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `unit_label` text NOT NULL,
  `unit_symbol` text NOT NULL,
  `unit_type` text NOT NULL,
  PRIMARY KEY (`unit_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `inv_measurement_units`
--

INSERT INTO `inv_measurement_units` (`unit_id`, `unit_label`, `unit_symbol`, `unit_type`) VALUES
(1, 'Millimetres', 'mm', 'Length'),
(2, 'Centremetres', 'cm', 'Length'),
(3, 'Metres', 'm', 'Length'),
(4, 'Grams', 'g', 'Weight'),
(5, 'Kilograms', 'kg', 'Weight'),
(6, 'Millilitres', 'ml', 'Volume'),
(7, 'Litres', 'l', 'Volume'),
(8, 'Pieces', 'pcs', 'Piece');

-- --------------------------------------------------------

--
-- Table structure for table `inv_statuses`
--

CREATE TABLE IF NOT EXISTS `inv_statuses` (
  `status_id` int(11) NOT NULL AUTO_INCREMENT,
  `status_name` varchar(191) NOT NULL,
  PRIMARY KEY (`status_id`),
  UNIQUE KEY `uq_status_name` (`status_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `inv_stock_movements`
--
-- An audit log of quantity changes; nothing reads the quantity from here.
--

CREATE TABLE IF NOT EXISTS `inv_stock_movements` (
  `move_id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `move_item_id` int(11) NOT NULL,
  `move_change` decimal(12,3) NOT NULL,
  `move_quantity_after` decimal(12,3) NOT NULL,
  `move_reason` varchar(20) NOT NULL,
  `move_note` varchar(255) DEFAULT NULL,
  `move_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`move_id`),
  KEY `idx_move_item` (`move_item_id`,`move_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `inv_suppliers`
--

CREATE TABLE IF NOT EXISTS `inv_suppliers` (
  `sup_id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `sup_name` varchar(191) NOT NULL,
  `sup_website` text DEFAULT NULL,
  PRIMARY KEY (`sup_id`),
  UNIQUE KEY `uq_sup_name` (`sup_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


CREATE TABLE IF NOT EXISTS inv_project_statuses (
    project_status_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    project_status_name VARCHAR(100) NOT NULL,
    PRIMARY KEY (project_status_id),
    UNIQUE KEY uq_project_status_name (project_status_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO inv_project_statuses
    (project_status_name)
VALUES
    ('Planning'),
    ('Active'),
    ('On Hold'),
    ('Complete'),
    ('Archived');


CREATE TABLE IF NOT EXISTS inv_projects (
    project_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    project_name VARCHAR(255) NOT NULL,
    project_reference VARCHAR(100) NULL,
    project_description TEXT NULL,
    project_status_id INT UNSIGNED NOT NULL,
    project_notes TEXT NULL,
    project_created TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    project_updated TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (project_id),
    KEY idx_project_status (project_status_id),

    CONSTRAINT fk_project_status
        FOREIGN KEY (project_status_id)
        REFERENCES inv_project_statuses(project_status_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


CREATE TABLE IF NOT EXISTS inv_project_assemblies (
    assembly_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    assembly_project_id INT UNSIGNED NOT NULL,
    assembly_name VARCHAR(255) NOT NULL,
    assembly_description TEXT NULL,
    assembly_notes TEXT NULL,
    assembly_sort_order INT NOT NULL DEFAULT 0,
    assembly_created TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    assembly_updated TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (assembly_id),
    KEY idx_assembly_project (assembly_project_id),

    CONSTRAINT fk_assembly_project
        FOREIGN KEY (assembly_project_id)
        REFERENCES inv_projects(project_id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


CREATE TABLE IF NOT EXISTS inv_assembly_items (
    assembly_item_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    assembly_id INT UNSIGNED NOT NULL,
    item_id INT NOT NULL,
    quantity_required DECIMAL(12,3) NOT NULL DEFAULT 1,
    quantity_allocated DECIMAL(12,3) NOT NULL DEFAULT 0,
    quantity_installed DECIMAL(12,3) NOT NULL DEFAULT 0,
    assembly_item_notes TEXT NULL,
    assembly_item_sort_order INT NOT NULL DEFAULT 0,

    PRIMARY KEY (assembly_item_id),

    UNIQUE KEY uq_assembly_item (
        assembly_id,
        item_id
    ),

    KEY idx_assembly_item_assembly (assembly_id),
    KEY idx_assembly_item_item (item_id),

    CONSTRAINT fk_assembly_item_assembly
        FOREIGN KEY (assembly_id)
        REFERENCES inv_project_assemblies(assembly_id)
        ON DELETE CASCADE,

    CONSTRAINT fk_assembly_item_item
        FOREIGN KEY (item_id)
        REFERENCES inv_items(item_id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `categories_items`
--
ALTER TABLE `categories_items`
  ADD CONSTRAINT `categories_items_ibfk_1` FOREIGN KEY (`cat_id`) REFERENCES `inv_categories` (`cat_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `categories_items_ibfk_2` FOREIGN KEY (`item_id`) REFERENCES `inv_items` (`item_id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `inv_item_attributes`
--
ALTER TABLE `inv_item_attributes`
  ADD CONSTRAINT `fk_item_attr_item` FOREIGN KEY (`item_id`) REFERENCES `inv_items` (`item_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_item_attr_attr` FOREIGN KEY (`attr_id`) REFERENCES `inv_attributes` (`attr_id`) ON DELETE CASCADE;

--
-- Constraints for table `inv_locations`
--
ALTER TABLE `inv_locations`
  ADD CONSTRAINT `fk_loc_parent` FOREIGN KEY (`loc_parent_id`) REFERENCES `inv_locations` (`loc_id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `inv_item_files`
--
ALTER TABLE `inv_item_files`
  ADD CONSTRAINT `fk_file_item` FOREIGN KEY (`file_item_id`) REFERENCES `inv_items` (`item_id`) ON DELETE CASCADE;

--
-- Constraints for table `inv_stock_movements`
--
ALTER TABLE `inv_stock_movements`
  ADD CONSTRAINT `fk_move_item` FOREIGN KEY (`move_item_id`) REFERENCES `inv_items` (`item_id`) ON DELETE CASCADE;

--
-- Constraints for table `inv_tool_loans`
--
ALTER TABLE `inv_tool_loans`
  ADD CONSTRAINT `fk_loan_item` FOREIGN KEY (`loan_item_id`) REFERENCES `inv_items` (`item_id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
