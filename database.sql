-- DriveSmart Car Rental System Database (6 Normalized 3NF InnoDB Tables)
CREATE DATABASE IF NOT EXISTS car_rental_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE car_rental_db;

-- Clean up old tables if re-importing
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS payments, reservations, cars, car_categories, users, offices, employees, customers;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. Offices (Multiple global & local branches)
CREATE TABLE offices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    office_name VARCHAR(100) NOT NULL,
    country VARCHAR(60) NOT NULL,
    city VARCHAR(60) NOT NULL,
    address VARCHAR(200) NOT NULL,
    phone VARCHAR(30) NOT NULL
) ENGINE=InnoDB;

-- 2. Car Categories (Normalized lookup table)
CREATE TABLE car_categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    category_name VARCHAR(50) NOT NULL UNIQUE,
    description VARCHAR(200) NOT NULL DEFAULT ''
) ENGINE=InnoDB;

-- 3. Users (Customers, Branch Employees & Administrators)
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    office_id INT DEFAULT NULL,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(120) NOT NULL UNIQUE,
    phone VARCHAR(30) NOT NULL,
    address VARCHAR(200) NOT NULL DEFAULT '',
    driver_license VARCHAR(50) NOT NULL DEFAULT '',
    password VARCHAR(255) NOT NULL,
    role ENUM('customer', 'employee', 'admin') NOT NULL DEFAULT 'customer',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (office_id) REFERENCES offices(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 4. Cars
CREATE TABLE cars (
    id INT AUTO_INCREMENT PRIMARY KEY,
    office_id INT NOT NULL,
    category_id INT NOT NULL,
    brand VARCHAR(50) NOT NULL,
    model VARCHAR(60) NOT NULL,
    year INT NOT NULL,
    transmission ENUM('Automatic', 'Manual') NOT NULL DEFAULT 'Automatic',
    fuel_type ENUM('Petrol', 'Diesel', 'Hybrid', 'Electric') NOT NULL DEFAULT 'Petrol',
    seats INT NOT NULL DEFAULT 5,
    color VARCHAR(30) NOT NULL DEFAULT 'White',
    daily_rate DECIMAL(10, 2) NOT NULL,
    plate_number VARCHAR(30) NOT NULL UNIQUE,
    status ENUM('Active', 'Rented', 'Out of service') NOT NULL DEFAULT 'Active',
    CHECK (daily_rate > 0),
    CHECK (seats BETWEEN 2 AND 15),
    FOREIGN KEY (office_id) REFERENCES offices(id) ON DELETE RESTRICT,
    FOREIGN KEY (category_id) REFERENCES car_categories(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 5. Reservations (Supports separate pickup & return offices + full lifecycle)
CREATE TABLE reservations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    car_id INT NOT NULL,
    pickup_office_id INT NOT NULL,
    return_office_id INT NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    total_cost DECIMAL(10, 2) NOT NULL,
    status ENUM('Confirmed', 'Picked Up', 'Returned', 'Cancelled') NOT NULL DEFAULT 'Confirmed',
    picked_up_at DATETIME DEFAULT NULL,
    returned_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CHECK (end_date > start_date),
    CHECK (total_cost > 0),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    FOREIGN KEY (car_id) REFERENCES cars(id) ON DELETE RESTRICT,
    FOREIGN KEY (pickup_office_id) REFERENCES offices(id) ON DELETE RESTRICT,
    FOREIGN KEY (return_office_id) REFERENCES offices(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 6. Payments
CREATE TABLE payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    reservation_id INT NOT NULL,
    amount DECIMAL(10, 2) NOT NULL,
    payment_date DATE NOT NULL,
    payment_method ENUM('Cash', 'Credit Card', 'Online') NOT NULL DEFAULT 'Credit Card',
    status ENUM('Pending', 'Paid', 'Refunded') NOT NULL DEFAULT 'Pending',
    CHECK (amount > 0),
    FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ============================================================
-- Sample Data for Testing All Components, Roles & Reports
-- ============================================================

-- Offices (Egypt, UAE, UK)
INSERT INTO offices (office_name, country, city, address, phone) VALUES
('Alexandria Corniche Branch', 'Egypt', 'Alexandria', '120 El Geish Rd, Stanley', '+20-3-555-0101'),
('Cairo Airport Branch', 'Egypt', 'Cairo', 'Terminal 3, Cairo International Airport', '+20-2-555-0202'),
('Dubai Marina Branch', 'UAE', 'Dubai', 'Marina Promenade, Tower B', '+971-4-555-0303'),
('London Heathrow Branch', 'UK', 'London', 'Bath Road, Heathrow Terminal 5', '+44-20-555-0404');

-- Car Categories
INSERT INTO car_categories (category_name, description) VALUES
('Economy', 'Fuel-efficient compact cars ideal for city driving'),
('Sedan', 'Comfortable mid-size vehicles for business and family trips'),
('SUV', 'Spacious sport utility vehicles for highways and group travel'),
('Luxury', 'Executive premium models with top comfort and performance');

-- Users (Password for ALL demo accounts: 123456)
INSERT INTO users (office_id, full_name, email, phone, address, driver_license, password, role) VALUES
(NULL, 'Ahmed Hassan', 'ahmed@example.com', '01012345678', '15 Smouha St, Alexandria', 'EG-DL-10021', '$2y$12$sIoITR57ETYCxsgQ5U0GmOfr2CXlaA2RWqX3R3zncBko/uI4gy5Zi', 'customer'),
(NULL, 'Sara Mohamed', 'sara@example.com', '01198765432', '42 Maadi St, Cairo', 'EG-DL-20455', '$2y$12$sIoITR57ETYCxsgQ5U0GmOfr2CXlaA2RWqX3R3zncBko/uI4gy5Zi', 'customer'),
(NULL, 'Omar Khaled', 'omar@example.com', '01234567890', '88 Sheikh Zayed Rd, Dubai', 'AE-DL-88910', '$2y$12$sIoITR57ETYCxsgQ5U0GmOfr2CXlaA2RWqX3R3zncBko/uI4gy5Zi', 'customer'),
(1, 'Youssef Adel', 'alex.staff@example.com', '01055510001', 'Alexandria Branch Desk', 'EMP-ALX-01', '$2y$12$sIoITR57ETYCxsgQ5U0GmOfr2CXlaA2RWqX3R3zncBko/uI4gy5Zi', 'employee'),
(2, 'Mona Tarek', 'cairo.staff@example.com', '01055520002', 'Cairo Airport Desk', 'EMP-CAI-02', '$2y$12$sIoITR57ETYCxsgQ5U0GmOfr2CXlaA2RWqX3R3zncBko/uI4gy5Zi', 'employee'),
(NULL, 'Admin User', 'admin@example.com', '01000000000', 'HQ Office, Alexandria', 'ADMIN-01', '$2y$12$sIoITR57ETYCxsgQ5U0GmOfr2CXlaA2RWqX3R3zncBko/uI4gy5Zi', 'admin');

-- Cars (12 cars across 4 offices and 4 categories)
INSERT INTO cars (office_id, category_id, brand, model, year, transmission, fuel_type, seats, color, daily_rate, plate_number, status) VALUES
(1, 2, 'Toyota', 'Corolla', 2024, 'Automatic', 'Petrol', 5, 'Silver', 850.00, 'ALX-101', 'Active'),
(1, 2, 'Hyundai', 'Elantra', 2023, 'Automatic', 'Petrol', 5, 'White', 800.00, 'ALX-202', 'Rented'),
(1, 3, 'Toyota', 'Fortuner', 2024, 'Automatic', 'Diesel', 7, 'Black', 2100.00, 'ALX-303', 'Active'),
(2, 3, 'Kia', 'Sportage', 2024, 'Automatic', 'Petrol', 5, 'Blue', 1450.00, 'CAI-404', 'Active'),
(2, 1, 'Nissan', 'Sunny', 2022, 'Manual', 'Petrol', 5, 'Gray', 550.00, 'CAI-505', 'Out of service'),
(2, 4, 'Mercedes', 'C200', 2024, 'Automatic', 'Hybrid', 5, 'Black', 3200.00, 'CAI-606', 'Rented'),
(2, 1, 'Suzuki', 'Swift', 2023, 'Manual', 'Petrol', 5, 'Red', 500.00, 'CAI-707', 'Active'),
(3, 4, 'Tesla', 'Model 3', 2024, 'Automatic', 'Electric', 5, 'White', 3500.00, 'DXB-808', 'Active'),
(3, 3, 'BMW', 'X3', 2024, 'Automatic', 'Petrol', 5, 'Blue', 2900.00, 'DXB-909', 'Active'),
(3, 1, 'Chevrolet', 'Optra', 2023, 'Automatic', 'Petrol', 5, 'Silver', 650.00, 'DXB-010', 'Active'),
(4, 1, 'Volkswagen', 'Golf', 2023, 'Manual', 'Hybrid', 5, 'Gray', 1200.00, 'LDN-111', 'Active'),
(4, 3, 'Audi', 'Q7', 2024, 'Automatic', 'Diesel', 7, 'Black', 3400.00, 'LDN-212', 'Active');

-- Reservations (Includes one-way rental example: pickup in Alexandria -> return in Cairo)
INSERT INTO reservations (user_id, car_id, pickup_office_id, return_office_id, start_date, end_date, total_cost, status, picked_up_at, returned_at) VALUES
(1, 1, 1, 1, DATE_ADD(CURDATE(), INTERVAL -10 DAY), DATE_ADD(CURDATE(), INTERVAL -7 DAY), 2550.00, 'Returned', DATE_ADD(NOW(), INTERVAL -10 DAY), DATE_ADD(NOW(), INTERVAL -7 DAY)),
(2, 4, 2, 2, DATE_ADD(CURDATE(), INTERVAL -6 DAY), DATE_ADD(CURDATE(), INTERVAL -3 DAY), 4350.00, 'Returned', DATE_ADD(NOW(), INTERVAL -6 DAY), DATE_ADD(NOW(), INTERVAL -3 DAY)),
(3, 8, 3, 3, DATE_ADD(CURDATE(), INTERVAL -4 DAY), DATE_ADD(CURDATE(), INTERVAL -2 DAY), 7000.00, 'Returned', DATE_ADD(NOW(), INTERVAL -4 DAY), DATE_ADD(NOW(), INTERVAL -2 DAY)),
(1, 2, 1, 2, DATE_ADD(CURDATE(), INTERVAL -1 DAY), DATE_ADD(CURDATE(), INTERVAL 2 DAY), 2400.00, 'Picked Up', DATE_ADD(NOW(), INTERVAL -1 DAY), NULL),
(2, 6, 2, 2, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 3 DAY), 9600.00, 'Picked Up', NOW(), NULL),
(1, 3, 1, 1, DATE_ADD(CURDATE(), INTERVAL 5 DAY), DATE_ADD(CURDATE(), INTERVAL 8 DAY), 6300.00, 'Confirmed', NULL, NULL),
(3, 11, 4, 4, DATE_ADD(CURDATE(), INTERVAL 7 DAY), DATE_ADD(CURDATE(), INTERVAL 10 DAY), 3600.00, 'Confirmed', NULL, NULL),
(2, 7, 2, 2, DATE_ADD(CURDATE(), INTERVAL -8 DAY), DATE_ADD(CURDATE(), INTERVAL -6 DAY), 1000.00, 'Cancelled', NULL, NULL);

-- Payments
INSERT INTO payments (reservation_id, amount, payment_date, payment_method, status) VALUES
(1, 2550.00, DATE_ADD(CURDATE(), INTERVAL -10 DAY), 'Credit Card', 'Paid'),
(2, 4350.00, DATE_ADD(CURDATE(), INTERVAL -6 DAY), 'Online', 'Paid'),
(3, 7000.00, DATE_ADD(CURDATE(), INTERVAL -4 DAY), 'Credit Card', 'Paid'),
(4, 2400.00, DATE_ADD(CURDATE(), INTERVAL -1 DAY), 'Cash', 'Paid'),
(5, 9600.00, CURDATE(), 'Credit Card', 'Paid'),
(6, 6300.00, CURDATE(), 'Cash', 'Pending'),
(7, 3600.00, CURDATE(), 'Online', 'Paid'),
(8, 1000.00, DATE_ADD(CURDATE(), INTERVAL -8 DAY), 'Credit Card', 'Refunded');
