-- database.sql

CREATE DATABASE IF NOT EXISTS parking_zones;
USE parking_zones;

-- Users table
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,          -- plain text (as requested)
    phone VARCHAR(20),
    vehicle_number VARCHAR(20),
    vehicle_type VARCHAR(50) DEFAULT 'Car',
    role ENUM('admin','user') DEFAULT 'user',
    verification_otp INT,
    otp_expires DATETIME,
    is_verified TINYINT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Parking slots table
CREATE TABLE parking_slots (
    id INT AUTO_INCREMENT PRIMARY KEY,
    slot_number VARCHAR(20) UNIQUE NOT NULL,
    floor INT DEFAULT 0,
    zone VARCHAR(10) DEFAULT 'A',
    location VARCHAR(50) DEFAULT 'samakhusi',   -- samakhusi / budhanikantha
    slot_type VARCHAR(50) DEFAULT 'Standard',   -- Standard, Premium, Handicap, EV
    hourly_rate DECIMAL(10,2) NOT NULL,
    status ENUM('Available','Occupied') DEFAULT 'Available',
    location_name VARCHAR(100),
    address TEXT,
    amenities TEXT,
    distance_to_landmark VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Bookings table
CREATE TABLE bookings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    slot_id INT NOT NULL,
    vehicle_number VARCHAR(20) NOT NULL,
    booking_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME,
    duration_hours INT DEFAULT 1,
    total_amount DECIMAL(10,2) NOT NULL,
    status ENUM('Active','Completed','Cancelled') DEFAULT 'Active',
    payment_status ENUM('Paid','Pending') DEFAULT 'Pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (slot_id) REFERENCES parking_slots(id) ON DELETE CASCADE
);

-- Optional payments table (if you want to track payments separately)
CREATE TABLE payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    payment_method VARCHAR(50),
    status VARCHAR(20),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
);