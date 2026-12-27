-- =====================================================================
--  FixMate database (CSE370)
--  One import sets up everything. Importing it again RESETS the database
--  to the demo data below, which is handy before a demonstration.
--
--  phpMyAdmin: Import tab -> choose this file -> Import
--
--  1. Tables       21 tables, 28 foreign keys (same as the schema diagram)
--  2. Demo data    every account's password is fixmate123
--  3. Triggers     the business rules that need more than one table
-- =====================================================================

CREATE DATABASE IF NOT EXISTS fixmate_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE fixmate_db;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS audit_logs, notifications, disputes, reviews, payments, status_logs, service_requests, offers, availability_slots, certificates, technician_services, services, service_categories, individual_technicians, company_technicians, companies, technicians, admins, customer_addresses, customers, users;
SET FOREIGN_KEY_CHECKS = 1;


-- =====================================================================
-- 1. TABLES (parents first)
-- =====================================================================

CREATE TABLE users (
    user_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name      VARCHAR(100) NOT NULL,
    phone          VARCHAR(15)  NOT NULL,
    password       VARCHAR(255) NOT NULL,
    role           ENUM('Customer','Technician','Admin') NOT NULL,
    account_status ENUM('Active','Suspended','Inactive') NOT NULL DEFAULT 'Active',
    nid            VARCHAR(20)  NULL,
    PRIMARY KEY (user_id),
    CONSTRAINT uq_users_phone UNIQUE (phone),
    CONSTRAINT uq_users_nid   UNIQUE (nid)
) ENGINE=InnoDB;

CREATE TABLE customers (
    user_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id),
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE customer_addresses (
    customer_id INT UNSIGNED     NOT NULL,
    address_no  TINYINT UNSIGNED NOT NULL,
    area        VARCHAR(60)      NOT NULL,
    street      VARCHAR(100)     NOT NULL,
    city        VARCHAR(40)      NOT NULL,
    details     VARCHAR(150)     NULL,
    PRIMARY KEY (customer_id, address_no),
    FOREIGN KEY (customer_id) REFERENCES customers(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE admins (
    user_id     INT UNSIGNED     NOT NULL,
    admin_level TINYINT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id),
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE technicians (
    user_id          INT UNSIGNED     NOT NULL,
    technician_type  ENUM('Company','Individual') NOT NULL,
    experience_years TINYINT UNSIGNED NOT NULL,
    avg_rating       DECIMAL(3,2)     NOT NULL DEFAULT 0.00,
    PRIMARY KEY (user_id),
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE companies (
    company_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name             VARCHAR(100) NOT NULL,
    trade_license_no VARCHAR(40)  NOT NULL,
    contact          VARCHAR(40)  NOT NULL,
    PRIMARY KEY (company_id)
) ENGINE=InnoDB;

CREATE TABLE company_technicians (
    technician_id INT UNSIGNED NOT NULL,
    company_id    INT UNSIGNED NOT NULL,
    joined_date   DATE         NOT NULL,
    PRIMARY KEY (technician_id),
    FOREIGN KEY (technician_id) REFERENCES technicians(user_id) ON DELETE CASCADE,
    FOREIGN KEY (company_id)    REFERENCES companies(company_id)
) ENGINE=InnoDB;

CREATE TABLE individual_technicians (
    technician_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (technician_id),
    FOREIGN KEY (technician_id) REFERENCES technicians(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE service_categories (
    category_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(40)  NOT NULL,
    PRIMARY KEY (category_id)
) ENGINE=InnoDB;

CREATE TABLE services (
    service_id          INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    category_id         INT UNSIGNED  NOT NULL,
    name                VARCHAR(80)   NOT NULL,
    base_inspection_fee DECIMAL(10,2) NOT NULL,
    PRIMARY KEY (service_id),
    FOREIGN KEY (category_id) REFERENCES service_categories(category_id)
) ENGINE=InnoDB;

CREATE TABLE technician_services (
    technician_id INT UNSIGNED NOT NULL,
    service_id    INT UNSIGNED NOT NULL,
    PRIMARY KEY (technician_id, service_id),
    FOREIGN KEY (technician_id) REFERENCES technicians(user_id) ON DELETE CASCADE,
    FOREIGN KEY (service_id)    REFERENCES services(service_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE certificates (
    cert_id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    technician_id      INT UNSIGNED NOT NULL,
    title              VARCHAR(120) NOT NULL,
    training_institute VARCHAR(120) NOT NULL,
    issue_date         DATE         NOT NULL,
    file_path          VARCHAR(255) NOT NULL,
    PRIMARY KEY (cert_id),
    FOREIGN KEY (technician_id) REFERENCES technicians(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE availability_slots (
    slot_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    technician_id INT UNSIGNED NOT NULL,
    day_of_week   ENUM('Saturday','Sunday','Monday','Tuesday','Wednesday','Thursday','Friday') NOT NULL,
    start_time    TIME NOT NULL,
    end_time      TIME NOT NULL,
    PRIMARY KEY (slot_id),
    FOREIGN KEY (technician_id) REFERENCES technicians(user_id) ON DELETE CASCADE,
    CONSTRAINT chk_slot_times CHECK (end_time > start_time)
) ENGINE=InnoDB;

CREATE TABLE offers (
    offer_id      INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    company_id    INT UNSIGNED  NULL,
    individual_id INT UNSIGNED  NULL,
    offer_type    ENUM('Voucher','Discount') NOT NULL,
    code          VARCHAR(20)   NOT NULL,
    value         DECIMAL(10,2) NOT NULL,
    expiry_date   DATE          NOT NULL,
    is_used       TINYINT(1)    NOT NULL DEFAULT 0,
    PRIMARY KEY (offer_id),
    FOREIGN KEY (company_id)    REFERENCES companies(company_id),
    FOREIGN KEY (individual_id) REFERENCES individual_technicians(technician_id),
    CONSTRAINT uq_offers_code UNIQUE (code),
    CONSTRAINT chk_offers_value CHECK (value > 0),
    CONSTRAINT chk_offers_issuer CHECK (
        (offer_type = 'Voucher'  AND company_id    IS NOT NULL AND individual_id IS NULL) OR
        (offer_type = 'Discount' AND individual_id IS NOT NULL AND company_id    IS NULL))
) ENGINE=InnoDB;

CREATE TABLE service_requests (
    request_id          INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    customer_id         INT UNSIGNED  NOT NULL,
    technician_id       INT UNSIGNED  NOT NULL,
    service_id          INT UNSIGNED  NOT NULL,
    slot_id             INT UNSIGNED  NOT NULL,
    request_date        DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    scheduled_date      DATE          NOT NULL,
    problem_description TEXT          NOT NULL,
    service_address     VARCHAR(255)  NOT NULL,
    service_charge      DECIMAL(10,2) NOT NULL,
    current_status      ENUM('Pending','Accepted','On_The_Way','Inspecting','In_Progress','Completed','Cancelled') NOT NULL DEFAULT 'Pending',
    PRIMARY KEY (request_id),
    FOREIGN KEY (customer_id)   REFERENCES customers(user_id),
    FOREIGN KEY (technician_id) REFERENCES technicians(user_id),
    FOREIGN KEY (service_id)    REFERENCES services(service_id),
    FOREIGN KEY (slot_id)       REFERENCES availability_slots(slot_id)
) ENGINE=InnoDB;

CREATE TABLE status_logs (
    request_id INT UNSIGNED      NOT NULL,
    log_no     SMALLINT UNSIGNED NOT NULL,
    status     ENUM('Pending','Accepted','On_The_Way','Inspecting','In_Progress','Completed','Cancelled') NOT NULL,
    changed_at DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (request_id, log_no),
    FOREIGN KEY (request_id) REFERENCES service_requests(request_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE payments (
    payment_id      INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    request_id      INT UNSIGNED  NOT NULL,
    offer_id        INT UNSIGNED  NULL,
    discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    amount          DECIMAL(10,2) NOT NULL,
    method          ENUM('Cash','bKash','Nagad','Card') NOT NULL,
    payment_status  ENUM('Pending','Paid','Failed') NOT NULL,
    paid_at         DATETIME      NULL,
    PRIMARY KEY (payment_id),
    UNIQUE (request_id),
    FOREIGN KEY (request_id) REFERENCES service_requests(request_id),
    FOREIGN KEY (offer_id)   REFERENCES offers(offer_id)
) ENGINE=InnoDB;

CREATE TABLE reviews (
    review_id         INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    request_id        INT UNSIGNED     NOT NULL,
    rating            TINYINT UNSIGNED NOT NULL,
    punctuality_score TINYINT UNSIGNED NOT NULL,
    comment           TEXT             NULL,
    created_at        DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (review_id),
    UNIQUE (request_id),
    FOREIGN KEY (request_id) REFERENCES service_requests(request_id),
    CONSTRAINT chk_reviews_scores CHECK (rating BETWEEN 1 AND 5 AND punctuality_score BETWEEN 1 AND 5)
) ENGINE=InnoDB;

CREATE TABLE disputes (
    dispute_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_id        INT UNSIGNED NOT NULL,
    filed_by          INT UNSIGNED NOT NULL,
    resolved_by       INT UNSIGNED NULL,
    category          ENUM('Overcharging','Incomplete_Work','No_Show','Damage') NOT NULL,
    description       TEXT         NOT NULL,
    resolution_status ENUM('Open','Under_Review','Resolved') NOT NULL DEFAULT 'Open',
    resolution_notes  TEXT         NULL,
    filed_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at       DATETIME     NULL,
    PRIMARY KEY (dispute_id),
    FOREIGN KEY (request_id)  REFERENCES service_requests(request_id),
    FOREIGN KEY (filed_by)    REFERENCES users(user_id),
    FOREIGN KEY (resolved_by) REFERENCES admins(user_id)
) ENGINE=InnoDB;

CREATE TABLE notifications (
    notification_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id         INT UNSIGNED NOT NULL,
    request_id      INT UNSIGNED NULL,
    type            VARCHAR(30)  NOT NULL,
    message         VARCHAR(255) NOT NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    read_at         DATETIME     NULL,
    PRIMARY KEY (notification_id),
    FOREIGN KEY (user_id)    REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (request_id) REFERENCES service_requests(request_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE audit_logs (
    log_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    performed_by INT UNSIGNED NOT NULL,
    action       VARCHAR(60)  NOT NULL,
    table_name   VARCHAR(40)  NOT NULL,
    record_id    INT UNSIGNED NOT NULL,
    logged_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (log_id),
    FOREIGN KEY (performed_by) REFERENCES users(user_id)
) ENGINE=InnoDB;

-- =====================================================================
-- 2. DEMO DATA
-- Recent bookings are dated around today, so the demo never looks old.
-- =====================================================================

INSERT INTO users (user_id, full_name, phone, password, role, account_status, nid) VALUES
(1,   'Jahid Hossain', '01812000001', 'fixmate123', 'Technician', 'Active',    '1988123456706'),
(2,   'Rahim Uddin',   '01711000001', 'fixmate123', 'Customer',   'Active',    '1990123456701'),
(3,   'Tahmid Rahman', '01700000001', 'fixmate123', 'Admin',      'Active',    NULL),
(4,   'Nusrat Jahan',  '01711000002', 'fixmate123', 'Customer',   'Active',    '1992123456702'),
(5,   'Tanvir Hasan',  '01711000003', 'fixmate123', 'Customer',   'Active',    '1995123456703'),
(6,   'Lamia Akter',   '01711000004', 'fixmate123', 'Customer',   'Suspended', '1998123456704'),
(101, 'Rashed Khan',   '01711000101', 'fixmate123', 'Technician', 'Active',    '1990000000101'),
(102, 'Karim Hossain', '01711000102', 'fixmate123', 'Technician', 'Active',    '1990000000102'),
(103, 'Sumon Das',     '01711000103', 'fixmate123', 'Technician', 'Active',    '1990000000103'),
(104, 'Jahid Hasan',   '01711000104', 'fixmate123', 'Technician', 'Active',    '1990000000104'),
(105, 'Nasir Ahmed',   '01711000105', 'fixmate123', 'Technician', 'Active',    '1990000000105'),
(106, 'Babul Mia',     '01711000106', 'fixmate123', 'Technician', 'Active',    '1990000000106'),
(107, 'Faruk Sheikh',  '01711000107', 'fixmate123', 'Technician', 'Active',    '1990000000107');

INSERT INTO admins (user_id, admin_level) VALUES (3, 1);
INSERT INTO customers (user_id) VALUES (2), (4), (5), (6);

INSERT INTO customer_addresses (customer_id, address_no, area, street, city, details) VALUES
(2, 1, 'Mohammadpur', 'House 12, Road 4',  'Dhaka', '3rd floor'),
(2, 2, 'Dhanmondi',   'House 9, Road 27',  'Dhaka', 'Office, level 5'),
(4, 1, 'Mirpur 10',   'Section 6, Lane 3', 'Dhaka', NULL),
(5, 1, 'Uttara',      'Sector 7, Road 15', 'Dhaka', 'Flat B4'),
(6, 1, 'Badda',       'Merul Road',        'Dhaka', NULL);

INSERT INTO technicians (user_id, technician_type, experience_years) VALUES
(1, 'Individual', 6), (101, 'Company', 5), (102, 'Company', 7), (103, 'Individual', 3),
(104, 'Individual', 6), (105, 'Company', 4), (106, 'Individual', 2), (107, 'Individual', 1);

INSERT INTO companies (company_id, name, trade_license_no, contact) VALUES
(1, 'Sharp Service Center', 'TL-1001', '01800000001'),
(2, 'LG Care',              'TL-1002', '01800000002'),
(3, 'Walton Service',       'TL-1003', '01800000003');

INSERT INTO company_technicians (technician_id, company_id, joined_date) VALUES
(101, 1, '2022-01-10'), (102, 2, '2020-03-15'), (105, 3, '2023-06-01');
INSERT INTO individual_technicians (technician_id) VALUES (1), (103), (104), (106), (107);

INSERT INTO service_categories (category_id, name) VALUES
(1, 'Plumber'), (2, 'Electrician'), (3, 'AC Technician'), (4, 'Others');

INSERT INTO services (service_id, category_id, name, base_inspection_fee) VALUES
(1, 1, 'Pipe leakage repair',        300.00),
(2, 1, 'Basin and tap fitting',      250.00),
(3, 2, 'Wiring fault check',         350.00),
(4, 2, 'Fan and light installation', 250.00),
(5, 3, 'AC servicing',               500.00),
(6, 3, 'AC gas refill',              800.00),
(7, 4, 'Furniture repair',           300.00),
(8, 4, 'Appliance repair',           450.00);

INSERT INTO technician_services (technician_id, service_id) VALUES
(1, 1), (1, 2), (101, 5), (101, 6), (102, 5), (102, 6), (103, 1), (103, 2),
(104, 3), (104, 4), (105, 3), (105, 4), (105, 8), (106, 7), (106, 8), (107, 1);

-- Faruk Sheikh (107) has NO certificate, so rule 2 hides him from customers
INSERT INTO certificates (technician_id, title, training_institute, issue_date, file_path) VALUES
(1,   'Plumbing Level 3',              'BMET Technical Training Centre', '2014-12-01', 'uploads/certificates/sample.pdf'),
(101, 'AC Repair Certificate',         'Sharp Training Academy',         '2021-05-01', 'uploads/certificates/sample.pdf'),
(102, 'AC Technician Diploma',         'LG Technical Institute',         '2019-08-20', 'uploads/certificates/sample.pdf'),
(103, 'Plumbing Certificate',          'Dhaka Polytechnic Institute',    '2022-02-11', 'uploads/certificates/sample.pdf'),
(104, 'Electrical Wiring Certificate', 'BITAC Dhaka',                    '2020-09-09', 'uploads/certificates/sample.pdf'),
(105, 'Electrical Appliance Diploma',  'Walton Training Center',         '2022-11-30', 'uploads/certificates/sample.pdf'),
(106, 'Furniture and Repair Course',   'Mirpur Technical School',        '2023-03-05', 'uploads/certificates/sample.pdf');

INSERT INTO availability_slots (slot_id, technician_id, day_of_week, start_time, end_time) VALUES
(1, 1, 'Saturday', '10:00', '12:00'),    (2, 1, 'Wednesday', '16:00', '18:00'),
(3, 101, 'Sunday', '09:00', '11:00'),    (4, 101, 'Tuesday', '15:00', '17:00'),
(5, 102, 'Monday', '10:00', '12:00'),    (6, 102, 'Thursday', '10:00', '12:00'),
(7, 103, 'Saturday', '09:00', '11:00'),  (8, 103, 'Tuesday', '16:00', '18:00'),
(9, 104, 'Sunday', '10:00', '12:00'),    (10, 104, 'Friday', '15:00', '17:00'),
(11, 105, 'Monday', '14:00', '16:00'),   (12, 105, 'Wednesday', '10:00', '12:00'),
(13, 106, 'Friday', '10:00', '12:00'),   (14, 107, 'Sunday', '18:00', '20:00');

INSERT INTO offers (offer_id, company_id, individual_id, offer_type, code, value, expiry_date, is_used) VALUES
(1, NULL, 1,    'Discount', 'JAHID50',   50.00, '2027-06-30', 1),
(2, 1,    NULL, 'Voucher',  'SHARP100', 100.00, '2029-12-31', 0),
(3, 2,    NULL, 'Voucher',  'LG150',    150.00, '2029-12-31', 0),
(4, NULL, 103,  'Discount', 'SUMON50',   50.00, '2029-12-31', 0),
(5, NULL, 104,  'Discount', 'HASAN50',   50.00, '2029-12-31', 0),
(6, NULL, 1,    'Discount', 'JAHID30',   30.00, '2029-12-31', 0),
(7, 1,    NULL, 'Voucher',  'SHARPOLD',  80.00, '2025-12-31', 0);   -- expired: shows rule 9

-- Jahid's bookings, September to December 2026
INSERT INTO service_requests
(request_id, customer_id, technician_id, service_id, slot_id, request_date, scheduled_date,
 problem_description, service_address, service_charge, current_status) VALUES
(1, 2, 1, 1, 1, '2026-09-08 10:30', '2026-09-12', 'Kitchen sink pipe leaking',  'House 12, Road 4, Mohammadpur, Dhaka', 300.00, 'Completed'),
(2, 2, 1, 2, 2, '2026-10-10 18:00', '2026-10-14', 'Bathroom tap is broken',     'House 12, Road 4, Mohammadpur, Dhaka', 250.00, 'Completed'),
(3, 2, 1, 1, 1, '2026-11-03 09:15', '2026-11-07', 'Water leaking under basin',  'House 12, Road 4, Mohammadpur, Dhaka', 300.00, 'Completed'),
(4, 2, 1, 1, 2, '2026-11-15 20:00', '2026-11-18', 'Pipe leak in the roof tank', 'House 12, Road 4, Mohammadpur, Dhaka', 300.00, 'Completed'),
(5, 2, 1, 2, 1, '2026-12-01 11:00', '2026-12-05', 'Install a new kitchen tap',  'House 12, Road 4, Mohammadpur, Dhaka', 250.00, 'Completed'),
(6, 2, 1, 1, 2, '2026-12-13 08:45', '2026-12-16', 'Leak behind the toilet',     'House 12, Road 4, Mohammadpur, Dhaka', 300.00, 'Completed'),
(7, 2, 1, 1, 1, '2026-12-08 19:30', '2026-12-12', 'Pipe making noise',          'House 12, Road 4, Mohammadpur, Dhaka', 300.00, 'Cancelled');

-- Other technicians: dates counted back from the most recent Monday, so each
-- one falls on the weekday of its slot whenever this file is imported
SET @monday = CURDATE() - INTERVAL WEEKDAY(CURDATE()) DAY;

INSERT INTO service_requests
(request_id, customer_id, technician_id, service_id, slot_id, request_date, scheduled_date,
 problem_description, service_address, service_charge, current_status) VALUES
(9,  4, 101, 5, 3,  @monday - INTERVAL 40 DAY, @monday - INTERVAL 36 DAY, 'AC is not cooling',          'Section 6, Lane 3, Mirpur 10, Dhaka', 500.00, 'Completed'),
(10, 5, 101, 6, 4,  @monday - INTERVAL 24 DAY, @monday - INTERVAL 20 DAY, 'AC needs a gas refill',      'Sector 7, Road 15, Uttara, Dhaka',    800.00, 'Completed'),
(11, 4, 102, 5, 5,  @monday - INTERVAL 32 DAY, @monday - INTERVAL 28 DAY, 'Yearly AC servicing',        'Section 6, Lane 3, Mirpur 10, Dhaka', 500.00, 'Completed'),
(12, 5, 102, 6, 6,  @monday - INTERVAL 22 DAY, @monday - INTERVAL 18 DAY, 'AC blowing warm air',        'Sector 7, Road 15, Uttara, Dhaka',    800.00, 'Completed'),
(13, 4, 103, 1, 8,  @monday - INTERVAL 31 DAY, @monday - INTERVAL 27 DAY, 'Bathroom pipe leaking',      'Section 6, Lane 3, Mirpur 10, Dhaka', 300.00, 'Completed'),
(14, 5, 103, 2, 7,  @monday - INTERVAL 13 DAY, @monday - INTERVAL 9 DAY,  'Replace the basin tap',      'Sector 7, Road 15, Uttara, Dhaka',    250.00, 'Completed'),
(15, 5, 104, 3, 9,  @monday - INTERVAL 19 DAY, @monday - INTERVAL 15 DAY, 'Switchboard sparks',         'Sector 7, Road 15, Uttara, Dhaka',    350.00, 'Completed'),
(16, 4, 105, 8, 12, @monday - INTERVAL 16 DAY, @monday - INTERVAL 12 DAY, 'Washing machine not working', 'Section 6, Lane 3, Mirpur 10, Dhaka', 450.00, 'Completed'),
(17, 4, 106, 7, 13, @monday - INTERVAL 14 DAY, @monday - INTERVAL 10 DAY, 'Wardrobe door is loose',     'Section 6, Lane 3, Mirpur 10, Dhaka', 300.00, 'Completed'),
(8,  2, 1,   2, 2,  @monday - INTERVAL 1 DAY,  @monday + INTERVAL 9 DAY,  'Replace basin tap',          'House 12, Road 4, Mohammadpur, Dhaka', 250.00, 'Pending'),
(18, 4, 103, 1, 7,  @monday - INTERVAL 1 DAY,  @monday + INTERVAL 12 DAY, 'Water dripping from ceiling', 'Section 6, Lane 3, Mirpur 10, Dhaka', 300.00, 'Accepted');

-- Payments. Jobs 6 and 17 are completed but still unpaid.
INSERT INTO payments (payment_id, request_id, offer_id, discount_amount, amount, method, payment_status, paid_at) VALUES
(1, 1, NULL,  0.00, 300.00, 'bKash', 'Paid', '2026-09-12 11:50'),
(2, 2, NULL,  0.00, 250.00, 'Cash',  'Paid', '2026-10-14 17:40'),
(3, 3, 1,    50.00, 250.00, 'Nagad', 'Paid', '2026-11-07 11:45'),
(4, 4, NULL,  0.00, 300.00, 'Card',  'Paid', '2026-11-18 17:50'),
(5, 5, NULL,  0.00, 250.00, 'bKash', 'Paid', '2026-12-05 11:30');

INSERT INTO payments (request_id, amount, method, payment_status, paid_at)
SELECT r.request_id, r.service_charge, ELT(1 + r.request_id MOD 4, 'Cash', 'bKash', 'Nagad', 'Card'),
       'Paid', TIMESTAMP(r.scheduled_date, s.end_time)
FROM service_requests r JOIN availability_slots s ON s.slot_id = r.slot_id
WHERE r.request_id BETWEEN 9 AND 16;

INSERT INTO reviews (request_id, rating, punctuality_score, comment, created_at) VALUES
(1,  5, 5, 'Fixed the leak quickly.',           '2026-09-12 20:00'),
(2,  4, 4, 'Good work, fair price.',            '2026-10-14 21:00'),
(9,  5, 4, 'AC cools well again.',              @monday - INTERVAL 35 DAY),
(10, 4, 4, 'Explained everything clearly.',     @monday - INTERVAL 19 DAY),
(11, 5, 5, 'Very professional.',                @monday - INTERVAL 27 DAY),
(12, 5, 4, 'Solved it in one visit.',           @monday - INTERVAL 17 DAY),
(13, 4, 5, 'On time and clean work.',           @monday - INTERVAL 26 DAY),
(15, 5, 5, 'Found the fault straight away.',    @monday - INTERVAL 14 DAY),
(16, 4, 3, 'A little late, but it works now.',  @monday - INTERVAL 11 DAY);

UPDATE technicians t SET avg_rating = COALESCE((
    SELECT AVG(v.rating) FROM reviews v
    JOIN service_requests r ON r.request_id = v.request_id
    WHERE r.technician_id = t.user_id), 0);

-- Timeline of every booking above, one row per step
INSERT INTO status_logs (request_id, log_no, status, changed_at)
SELECT r.request_id, x.step, x.status,
       CASE x.step WHEN 1 THEN r.request_date
                   WHEN 2 THEN r.request_date + INTERVAL 2 HOUR
                   ELSE TIMESTAMP(r.scheduled_date, s.start_time) + INTERVAL (x.step * 25 - 105) MINUTE END
FROM service_requests r
JOIN availability_slots s ON s.slot_id = r.slot_id
JOIN (SELECT 1 AS step, 'Pending' AS status UNION SELECT 2, 'Accepted'    UNION SELECT 3, 'On_The_Way'
      UNION SELECT 4, 'Inspecting'          UNION SELECT 5, 'In_Progress' UNION SELECT 6, 'Completed') x
  ON x.step = 1 OR r.current_status = 'Completed' OR (r.current_status = 'Accepted' AND x.step = 2);
INSERT INTO status_logs VALUES (7, 2, 'Cancelled', '2026-12-09 09:00');

INSERT INTO disputes (dispute_id, request_id, filed_by, category, description, resolution_status, filed_at) VALUES
(1, 14, 5, 'Incomplete_Work', 'The tap started dripping again after two days.', 'Open',         @monday - INTERVAL 6 DAY),
(2, 16, 4, 'Overcharging',    'I was asked for extra money at the door.',       'Under_Review', @monday - INTERVAL 9 DAY);

INSERT INTO audit_logs (performed_by, action, table_name, record_id, logged_at)
SELECT IF(l.status IN ('Pending', 'Cancelled'), r.customer_id, r.technician_id),
       IF(l.status = 'Pending', 'BOOKING_CREATED', CONCAT('STATUS_', UPPER(l.status))),
       'service_requests', r.request_id, l.changed_at
FROM status_logs l JOIN service_requests r ON r.request_id = l.request_id
UNION ALL
SELECT r.customer_id, CONCAT('PAYMENT_', UPPER(p.method)), 'payments', p.payment_id, p.paid_at
FROM payments p JOIN service_requests r ON r.request_id = p.request_id
UNION ALL
SELECT filed_by, 'DISPUTE_OPEN', 'disputes', dispute_id, filed_at FROM disputes
UNION ALL
SELECT 3, 'DISPUTE_UNDER_REVIEW', 'disputes', 2, @monday - INTERVAL 8 DAY
ORDER BY 5;

INSERT INTO notifications (user_id, request_id, type, message, created_at) VALUES
(1,   8,  'Booking', 'New booking #8 is waiting for you to accept it.', @monday - INTERVAL 1 DAY),
(103, 18, 'Booking', 'New booking #18 is waiting for you to accept it.', @monday - INTERVAL 1 DAY),
(4,   18, 'Status',  'Booking #18 is now Accepted.',                     @monday - INTERVAL 1 DAY),
(2,   6,  'Status',  'Booking #6 is now Completed. You can pay and leave a review.', '2026-12-16 16:45'),
(4,   16, 'Dispute', 'Your dispute #2 is now Under Review.',             @monday - INTERVAL 8 DAY);


-- =====================================================================
-- 3. TRIGGERS
-- The website runs  SET @app_user_id = <logged-in user>  on every page,
-- so the audit log knows who made each change. A rule that is broken
-- raises an error, and the website shows its message to the user.
-- =====================================================================
DELIMITER $$

-- Rule 3: a slot cannot be booked twice on the same date
CREATE TRIGGER booking_before_insert BEFORE INSERT ON service_requests FOR EACH ROW
BEGIN
    IF NOT EXISTS (SELECT 1 FROM availability_slots
                   WHERE slot_id = NEW.slot_id AND technician_id = NEW.technician_id
                     AND day_of_week = DAYNAME(NEW.scheduled_date)) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This technician has no such slot on that date.';
    END IF;
    IF EXISTS (SELECT 1 FROM service_requests
               WHERE slot_id = NEW.slot_id AND scheduled_date = NEW.scheduled_date
                 AND current_status <> 'Cancelled') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This slot is already booked for that date. Please choose another.';
    END IF;
END$$

-- Rules 4 and 12: a new booking starts the timeline, the audit log and a notification
CREATE TRIGGER booking_after_insert AFTER INSERT ON service_requests FOR EACH ROW
BEGIN
    INSERT INTO status_logs (request_id, log_no, status) VALUES (NEW.request_id, 1, NEW.current_status);
    INSERT INTO audit_logs (performed_by, action, table_name, record_id)
    VALUES (COALESCE(@app_user_id, NEW.customer_id), 'BOOKING_CREATED', 'service_requests', NEW.request_id);
    INSERT INTO notifications (user_id, request_id, type, message)
    VALUES (NEW.technician_id, NEW.request_id, 'Booking',
            CONCAT('New booking #', NEW.request_id, ' is waiting for you to accept it.')),
           (NEW.customer_id, NEW.request_id, 'Booking',
            CONCAT('Booking #', NEW.request_id, ' is confirmed and waiting for the technician.'));
END$$

-- Rule 4: status moves one step at a time; cancelling is possible only before the work starts
CREATE TRIGGER booking_before_update BEFORE UPDATE ON service_requests FOR EACH ROW
BEGIN
    IF NEW.current_status <> OLD.current_status AND NOT (
           (OLD.current_status = 'Pending'     AND NEW.current_status IN ('Accepted', 'Cancelled'))
        OR (OLD.current_status = 'Accepted'    AND NEW.current_status IN ('On_The_Way', 'Cancelled'))
        OR (OLD.current_status = 'On_The_Way'  AND NEW.current_status = 'Inspecting')
        OR (OLD.current_status = 'Inspecting'  AND NEW.current_status = 'In_Progress')
        OR (OLD.current_status = 'In_Progress' AND NEW.current_status = 'Completed')) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'The job status must move one step at a time, in order.';
    END IF;
END$$

-- Rules 4 and 12: every status change is saved in the timeline and the audit log
CREATE TRIGGER booking_after_update AFTER UPDATE ON service_requests FOR EACH ROW
BEGIN
    IF NEW.current_status <> OLD.current_status THEN
        INSERT INTO status_logs (request_id, log_no, status)
        SELECT NEW.request_id, MAX(log_no) + 1, NEW.current_status FROM status_logs WHERE request_id = NEW.request_id;
        INSERT INTO audit_logs (performed_by, action, table_name, record_id)
        VALUES (COALESCE(@app_user_id, NEW.technician_id), CONCAT('STATUS_', UPPER(NEW.current_status)),
                'service_requests', NEW.request_id);
        INSERT INTO notifications (user_id, request_id, type, message)
        VALUES (IF(NEW.current_status = 'Cancelled', NEW.technician_id, NEW.customer_id), NEW.request_id, 'Status',
                CONCAT('Booking #', NEW.request_id, ' is now ', REPLACE(NEW.current_status, '_', ' '), '.',
                       IF(NEW.current_status = 'Completed', ' You can pay and leave a review.', '')));
    END IF;
END$$

-- Rules 6 and 9: check the job and the offer, then work out the amount
CREATE TRIGGER payment_before_insert BEFORE INSERT ON payments FOR EACH ROW
BEGIN
    DECLARE v_status VARCHAR(20);
    DECLARE v_charge DECIMAL(10,2);
    DECLARE v_technician INT UNSIGNED;
    DECLARE v_value DECIMAL(10,2) DEFAULT NULL;

    SELECT current_status, service_charge, technician_id INTO v_status, v_charge, v_technician
    FROM service_requests WHERE request_id = NEW.request_id;
    IF v_status <> 'Completed' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Only a completed job can be paid.';
    END IF;

    SET NEW.discount_amount = 0;
    IF NEW.offer_id IS NOT NULL THEN
        SELECT o.value INTO v_value
        FROM offers o LEFT JOIN company_technicians ct ON ct.company_id = o.company_id AND ct.technician_id = v_technician
        WHERE o.offer_id = NEW.offer_id AND o.is_used = 0 AND o.expiry_date >= CURDATE()
          AND (o.individual_id = v_technician OR ct.technician_id IS NOT NULL);
        IF v_value IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This offer is used, expired, or not from this technician.';
        END IF;
        SET NEW.discount_amount = LEAST(v_value, v_charge);
    END IF;
    SET NEW.amount = v_charge - NEW.discount_amount;
END$$

-- Rules 9 and 12: the offer is used up, and the payment is logged
CREATE TRIGGER payment_after_insert AFTER INSERT ON payments FOR EACH ROW
BEGIN
    UPDATE offers SET is_used = 1 WHERE offer_id = NEW.offer_id;
    INSERT INTO audit_logs (performed_by, action, table_name, record_id)
    SELECT COALESCE(@app_user_id, customer_id), CONCAT('PAYMENT_', UPPER(NEW.method)), 'payments', NEW.payment_id
    FROM service_requests WHERE request_id = NEW.request_id;
    INSERT INTO notifications (user_id, request_id, type, message)
    SELECT technician_id, request_id, 'Payment', CONCAT('Tk ', NEW.amount, ' was paid for booking #', request_id, '.')
    FROM service_requests WHERE request_id = NEW.request_id;
END$$

-- Rule 7: only a completed job can be reviewed (UNIQUE allows one review per job)
CREATE TRIGGER review_before_insert BEFORE INSERT ON reviews FOR EACH ROW
BEGIN
    IF (SELECT current_status FROM service_requests WHERE request_id = NEW.request_id) <> 'Completed' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Only a completed job can be reviewed.';
    END IF;
END$$

-- Rule 7: the technician's average rating is recalculated
CREATE TRIGGER review_after_insert AFTER INSERT ON reviews FOR EACH ROW
BEGIN
    DECLARE v_technician INT UNSIGNED;
    SELECT technician_id INTO v_technician FROM service_requests WHERE request_id = NEW.request_id;
    UPDATE technicians SET avg_rating = (
        SELECT AVG(v.rating) FROM reviews v JOIN service_requests r ON r.request_id = v.request_id
        WHERE r.technician_id = v_technician)
    WHERE user_id = v_technician;
END$$

-- Rule 12: a new dispute is logged
CREATE TRIGGER dispute_after_insert AFTER INSERT ON disputes FOR EACH ROW
BEGIN
    INSERT INTO audit_logs (performed_by, action, table_name, record_id)
    VALUES (NEW.filed_by, 'DISPUTE_OPEN', 'disputes', NEW.dispute_id);
    INSERT INTO notifications (user_id, request_id, type, message)
    SELECT user_id, NEW.request_id, 'Dispute', CONCAT('New dispute #', NEW.dispute_id, ' on booking #', NEW.request_id, '.')
    FROM admins;
END$$

-- Rule 10: Open -> Under_Review -> Resolved, and resolving needs notes
CREATE TRIGGER dispute_before_update BEFORE UPDATE ON disputes FOR EACH ROW
BEGIN
    IF NEW.resolution_status <> OLD.resolution_status AND NOT (
           (OLD.resolution_status = 'Open'         AND NEW.resolution_status = 'Under_Review')
        OR (OLD.resolution_status = 'Under_Review' AND NEW.resolution_status = 'Resolved')) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A dispute moves only forward: Open, Under Review, Resolved.';
    END IF;
    IF NEW.resolution_status = 'Resolved' AND (NEW.resolved_by IS NULL OR TRIM(COALESCE(NEW.resolution_notes, '')) = '') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Write resolution notes before resolving the dispute.';
    END IF;
END$$

-- Rule 12: every dispute update is logged, and both parties are told
CREATE TRIGGER dispute_after_update AFTER UPDATE ON disputes FOR EACH ROW
BEGIN
    IF NEW.resolution_status <> OLD.resolution_status THEN
        INSERT INTO audit_logs (performed_by, action, table_name, record_id)
        VALUES (COALESCE(@app_user_id, NEW.resolved_by, NEW.filed_by),
                CONCAT('DISPUTE_', UPPER(NEW.resolution_status)), 'disputes', NEW.dispute_id);
        INSERT INTO notifications (user_id, request_id, type, message)
        SELECT u.user_id, NEW.request_id, 'Dispute',
               CONCAT('Dispute #', NEW.dispute_id, ' is now ', REPLACE(NEW.resolution_status, '_', ' '), '.')
        FROM service_requests r JOIN users u ON u.user_id IN (r.customer_id, r.technician_id)
        WHERE r.request_id = NEW.request_id;
    END IF;
END$$

DELIMITER ;
