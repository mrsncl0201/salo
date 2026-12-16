CREATE DATABASE IF NOT EXISTS salo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE salo;
-- 1. USER
CREATE TABLE `USER` (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    phone_number VARCHAR(20)
) ENGINE=InnoDB;
-- 2. ACCOUNT
CREATE TABLE ACCOUNT (
    account_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL UNIQUE,
    email VARCHAR(255) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('customer', 'provider', 'admin') NOT NULL DEFAULT 'customer',
    account_status ENUM('active', 'suspended') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_login DATETIME NULL,
    FOREIGN KEY (user_id) REFERENCES `USER`(user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;
-- 3. ADMIN
CREATE TABLE ADMIN (
    admin_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL UNIQUE,
    admin_level ENUM('admin', 'superadmin') NOT NULL DEFAULT 'admin',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES `USER`(user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;
-- 4. PROVIDER
CREATE TABLE PROVIDER (
    provider_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL UNIQUE,
    business_name VARCHAR(150) NOT NULL,
    business_email VARCHAR(255),
    business_phone VARCHAR(20),
    business_address VARCHAR(255),
    business_description TEXT,
    registration_status ENUM(
        'pending', 'approved', 'rejected', 'suspended'
    ) NOT NULL DEFAULT 'pending',
    approved_by_admin_id INT NULL,
    approval_date DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES `USER`(user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    FOREIGN KEY (approved_by_admin_id) REFERENCES ADMIN(admin_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;
-- 5. LISTING_CATEGORY
CREATE TABLE LISTING_CATEGORY (
    category_id INT AUTO_INCREMENT PRIMARY KEY,
    category_name VARCHAR(100) NOT NULL UNIQUE,
    description TEXT
) ENGINE=InnoDB;
-- 6. LISTING
CREATE TABLE LISTING (
    listing_id INT AUTO_INCREMENT PRIMARY KEY,
    provider_id INT NOT NULL,
    category_id INT NOT NULL,
    listing_name VARCHAR(150) NOT NULL,
    description TEXT,
    price DECIMAL(10,2) NOT NULL,
    pricing_type ENUM(
        'fixed', 'per_hour', 'per_guest', 'custom'
    ) NOT NULL DEFAULT 'fixed',
    location VARCHAR(255),
    image_path VARCHAR(255) NULL,
    listing_status ENUM(
        'pending', 'active', 'rejected', 'inactive'
    ) NOT NULL DEFAULT 'pending',
    moderated_by_admin_id INT NULL,
    moderation_date DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (provider_id) REFERENCES PROVIDER(provider_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    FOREIGN KEY (category_id) REFERENCES LISTING_CATEGORY(category_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    FOREIGN KEY (moderated_by_admin_id) REFERENCES ADMIN(admin_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_listing_price CHECK (price >= 0)
) ENGINE=InnoDB;
-- 7. EVENT_TYPE
CREATE TABLE EVENT_TYPE (
    event_type_id INT AUTO_INCREMENT PRIMARY KEY,
    type_name VARCHAR(100) NOT NULL UNIQUE,
    description TEXT
) ENGINE=InnoDB;
-- 8. EVENT
CREATE TABLE EVENT (
    event_id INT AUTO_INCREMENT PRIMARY KEY,
    customer_user_id INT NOT NULL,
    event_type_id INT NOT NULL,
    event_name VARCHAR(150) NOT NULL,
    event_description TEXT,
    event_date DATE NOT NULL,
    event_location VARCHAR(255),
    guest_count INT NOT NULL DEFAULT 1,
    event_status ENUM(
        'planning', 'booked', 'completed', 'cancelled'
    ) NOT NULL DEFAULT 'planning',
    visibility ENUM('private', 'open') NOT NULL DEFAULT 'private',
    requires_approval TINYINT(1) NOT NULL DEFAULT 0,
    deleted_at DATETIME NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_user_id) REFERENCES `USER`(user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    FOREIGN KEY (event_type_id) REFERENCES EVENT_TYPE(event_type_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_event_guest_count CHECK (guest_count >= 0)
) ENGINE=InnoDB;
-- 9. BOOKING
CREATE TABLE BOOKING (
    booking_id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT NOT NULL,
    listing_id INT NOT NULL,
    booking_date DATE NOT NULL,
    start_time TIME NULL,
    end_time TIME NULL,
    agreed_price DECIMAL(10,2) NOT NULL,
    booking_notes TEXT NULL,
    booking_status ENUM(
        'pending', 'pending_changes_requested', 'confirmed',
        'rejected', 'cancelled', 'completed'
    ) NOT NULL DEFAULT 'pending',
    cancelled_at DATETIME NULL,
    replaced_by_booking_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_booking_replaced_by_booking_id (replaced_by_booking_id),
    FOREIGN KEY (event_id) REFERENCES `EVENT`(event_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    FOREIGN KEY (listing_id) REFERENCES LISTING(listing_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_booking_replaced_by_booking FOREIGN KEY (replaced_by_booking_id)
        REFERENCES BOOKING(booking_id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_booking_price CHECK (agreed_price >= 0),
    CONSTRAINT chk_booking_times CHECK (
        start_time IS NULL OR end_time IS NULL OR end_time > start_time
    )
) ENGINE=InnoDB;
-- 10. PAYMENT
CREATE TABLE PAYMENT (
    payment_id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    payment_date DATETIME NULL,
    payment_method VARCHAR(50),
    payment_status ENUM(
        'pending', 'cash_due', 'proof_submitted', 'paid', 'rejected', 'failed', 'refunded'
    ) NOT NULL DEFAULT 'pending',
    reference_number VARCHAR(100),
    proof_image_path VARCHAR(255) NULL,
    proof_submitted_at DATETIME NULL,
    reviewed_by_admin_id INT NULL,
    reviewed_at DATETIME NULL,
    rejection_reason TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (booking_id) REFERENCES BOOKING(booking_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    FOREIGN KEY (reviewed_by_admin_id) REFERENCES ADMIN(admin_id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_payment_amount CHECK (amount > 0),
    UNIQUE KEY uq_payment_reference (reference_number)
) ENGINE=InnoDB;
-- 11. REVIEW
CREATE TABLE REVIEW (
    review_id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL UNIQUE,
    customer_user_id INT NOT NULL,
    rating TINYINT NOT NULL,
    comment TEXT,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (booking_id) REFERENCES BOOKING(booking_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    FOREIGN KEY (customer_user_id) REFERENCES `USER`(user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_review_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB;
-- 14. FAVORITE
CREATE TABLE FAVORITE (
    user_id INT NOT NULL,
    listing_id INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, listing_id),
    FOREIGN KEY (user_id) REFERENCES `USER`(user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    FOREIGN KEY (listing_id) REFERENCES LISTING(listing_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;
-- 15. NOTIFICATION
CREATE TABLE NOTIFICATION (
    notification_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(150) NOT NULL,
    message TEXT NOT NULL,
    notification_type VARCHAR(50),
    link_url VARCHAR(255) NULL,
    is_read BOOLEAN NOT NULL DEFAULT FALSE,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES `USER`(user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;
-- 16. ADMIN_ACTIVITY_LOG
CREATE TABLE ADMIN_ACTIVITY_LOG (
    activity_id INT AUTO_INCREMENT PRIMARY KEY,
    admin_id INT NOT NULL,
    action VARCHAR(100) NOT NULL,
    target_type VARCHAR(50),
    target_id INT,
    details TEXT,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES ADMIN(admin_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;
-- 17. EVENT INVITES
CREATE TABLE event_invites (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT NOT NULL,
    invited_user_id INT NULL,
    invited_email VARCHAR(255) NOT NULL,
    token VARCHAR(64) NOT NULL UNIQUE,
    status ENUM('pending', 'accepted', 'declined', 'revoked') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    responded_at DATETIME NULL,
    UNIQUE KEY uq_event_invite_email (event_id, invited_email),
    CONSTRAINT fk_event_invites_event FOREIGN KEY (event_id) REFERENCES `EVENT`(event_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_event_invites_user FOREIGN KEY (invited_user_id) REFERENCES `USER`(user_id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;
-- 18. EVENT PARTICIPANTS
CREATE TABLE event_participants (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT NOT NULL,
    user_id INT NOT NULL,
    status ENUM('going', 'pending_approval', 'declined', 'removed') NOT NULL DEFAULT 'going',
    joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_event_participant (event_id, user_id),
    CONSTRAINT fk_event_participants_event FOREIGN KEY (event_id) REFERENCES `EVENT`(event_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_event_participants_user FOREIGN KEY (user_id) REFERENCES `USER`(user_id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;