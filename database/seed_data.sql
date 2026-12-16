USE salo;

-- =========================================================
-- Salo demo seed data
-- Demo login password for every seeded account: password
-- This script is designed to be rerun without adding duplicate
-- rows for the fixed seed IDs. Use on the Salo demo database.
-- =========================================================

SET FOREIGN_KEY_CHECKS = 0;

-- Clear only the fixed demo ID ranges so rerunning this file
-- produces the same sample dataset. Existing records outside
-- these ranges are left untouched.
DELETE FROM ADMIN_ACTIVITY_LOG WHERE activity_id BETWEEN 1 AND 10;
DELETE FROM NOTIFICATION WHERE notification_id BETWEEN 1 AND 15;
DELETE FROM FAVORITE WHERE user_id = 1 AND listing_id BETWEEN 1 AND 40;
DELETE FROM REVIEW WHERE review_id BETWEEN 1 AND 5;
DELETE FROM PAYMENT WHERE payment_id BETWEEN 1 AND 8;
DELETE FROM BOOKING WHERE booking_id BETWEEN 1 AND 12;
DELETE FROM `EVENT` WHERE event_id BETWEEN 1 AND 5;
DELETE FROM LISTING WHERE listing_id BETWEEN 1 AND 40;
DELETE FROM PROVIDER WHERE provider_id BETWEEN 1 AND 10;
DELETE FROM ADMIN WHERE admin_id = 1;
DELETE FROM ACCOUNT WHERE account_id BETWEEN 1 AND 12;
DELETE FROM `USER` WHERE user_id BETWEEN 1 AND 12;
DELETE FROM EVENT_TYPE WHERE event_type_id BETWEEN 1 AND 8;
DELETE FROM LISTING_CATEGORY WHERE category_id BETWEEN 1 AND 10;

SET FOREIGN_KEY_CHECKS = 1;

-- =========================================================
-- 1. USERS
-- =========================================================
INSERT INTO `USER` (user_id, first_name, last_name, phone_number) VALUES
(1, 'John', 'Appleseed', '09171234567'),
(2, 'Avery', 'Santos', '09181230001'),
(3, 'Mia', 'Reyes', '09181230002'),
(4, 'Liam', 'Cruz', '09181230003'),
(5, 'Sofia', 'Garcia', '09181230004'),
(6, 'Noah', 'Mendoza', '09181230005'),
(7, 'Isabella', 'Flores', '09181230006'),
(8, 'Ethan', 'Ramos', '09181230007'),
(9, 'Chloe', 'Navarro', '09181230008'),
(10, 'Lucas', 'Castillo', '09181230009'),
(11, 'Amara', 'Villanueva', '09181230010'),
(12, 'Daniel', 'Bautista', '09181230011');

-- =========================================================
-- 2. ACCOUNTS
-- All demo accounts use bcrypt hash for password: password
-- =========================================================
INSERT INTO ACCOUNT
(account_id, user_id, email, password_hash, role, account_status, created_at)
VALUES
(1, 1, 'john.appleseed@example.com', '$2y$10$pQJ2JZ3vVtAOTWiuavxGUe98hvh6QJxe1ccAuPMMSuRUU1lmyUcTW', 'customer', 'active', '2026-11-01 09:00:00'),
(2, 2, 'admin@salo.test', '$2y$10$pQJ2JZ3vVtAOTWiuavxGUe98hvh6QJxe1ccAuPMMSuRUU1lmyUcTW', 'admin', 'active', '2026-11-01 09:00:00'),
(3, 3, 'mia.reyes@salo.test', '$2y$10$pQJ2JZ3vVtAOTWiuavxGUe98hvh6QJxe1ccAuPMMSuRUU1lmyUcTW', 'provider', 'active', '2026-11-01 09:00:00'),
(4, 4, 'liam.cruz@salo.test', '$2y$10$pQJ2JZ3vVtAOTWiuavxGUe98hvh6QJxe1ccAuPMMSuRUU1lmyUcTW', 'provider', 'active', '2026-11-01 09:00:00'),
(5, 5, 'sofia.garcia@salo.test', '$2y$10$pQJ2JZ3vVtAOTWiuavxGUe98hvh6QJxe1ccAuPMMSuRUU1lmyUcTW', 'provider', 'active', '2026-11-01 09:00:00'),
(6, 6, 'noah.mendoza@salo.test', '$2y$10$pQJ2JZ3vVtAOTWiuavxGUe98hvh6QJxe1ccAuPMMSuRUU1lmyUcTW', 'provider', 'active', '2026-11-01 09:00:00'),
(7, 7, 'isabella.flores@salo.test', '$2y$10$pQJ2JZ3vVtAOTWiuavxGUe98hvh6QJxe1ccAuPMMSuRUU1lmyUcTW', 'provider', 'active', '2026-11-01 09:00:00'),
(8, 8, 'ethan.ramos@salo.test', '$2y$10$pQJ2JZ3vVtAOTWiuavxGUe98hvh6QJxe1ccAuPMMSuRUU1lmyUcTW', 'provider', 'active', '2026-11-01 09:00:00'),
(9, 9, 'chloe.navarro@salo.test', '$2y$10$pQJ2JZ3vVtAOTWiuavxGUe98hvh6QJxe1ccAuPMMSuRUU1lmyUcTW', 'provider', 'active', '2026-11-01 09:00:00'),
(10, 10, 'lucas.castillo@salo.test', '$2y$10$pQJ2JZ3vVtAOTWiuavxGUe98hvh6QJxe1ccAuPMMSuRUU1lmyUcTW', 'provider', 'active', '2026-11-01 09:00:00'),
(11, 11, 'amara.villanueva@salo.test', '$2y$10$pQJ2JZ3vVtAOTWiuavxGUe98hvh6QJxe1ccAuPMMSuRUU1lmyUcTW', 'provider', 'active', '2026-11-01 09:00:00'),
(12, 12, 'daniel.bautista@salo.test', '$2y$10$pQJ2JZ3vVtAOTWiuavxGUe98hvh6QJxe1ccAuPMMSuRUU1lmyUcTW', 'provider', 'active', '2026-11-01 09:00:00');

-- =========================================================
-- 3. ADMIN
-- =========================================================
INSERT INTO ADMIN (admin_id, user_id, admin_level, created_at)
VALUES (1, 2, 'superadmin', '2026-11-01 09:00:00');

-- =========================================================
-- 4. PROVIDERS
-- =========================================================
INSERT INTO PROVIDER
(provider_id, user_id, business_name, business_email, business_phone,
 business_address, business_description, registration_status,
 approved_by_admin_id, approval_date, created_at)
VALUES
(1, 3, 'Mia Events Studio', 'hello@miaevents.test', '09181230002', 'Cagayan de Oro City', 'Event styling, coordination, and intimate celebrations.', 'approved', 1, '2026-11-01 10:00:00', '2026-11-01 09:00:00'),
(2, 4, 'Cruz Catering Co.', 'bookings@cruzcatering.test', '09181230003', 'Cagayan de Oro City', 'Filipino and international catering packages.', 'approved', 1, '2026-11-01 10:05:00', '2026-11-01 09:00:00'),
(3, 5, 'Sofia Blooms', 'orders@sofiablooms.test', '09181230004', 'Cagayan de Oro City', 'Fresh floral arrangements and event installations.', 'approved', 1, '2026-11-01 10:10:00', '2026-11-01 09:00:00'),
(4, 6, 'Noah Photo and Film', 'hello@noahphoto.test', '09181230005', 'Cagayan de Oro City', 'Photography and highlight films for special occasions.', 'approved', 1, '2026-11-01 10:15:00', '2026-11-01 09:00:00'),
(5, 7, 'Bella Venue Spaces', 'events@bellavenue.test', '09181230006', 'Cagayan de Oro City', 'Flexible indoor venues for private celebrations.', 'approved', 1, '2026-11-01 10:20:00', '2026-11-01 09:00:00'),
(6, 8, 'Ethan Sound and Lights', 'rentals@ethansound.test', '09181230007', 'Cagayan de Oro City', 'Sound systems, lighting, and event equipment.', 'approved', 1, '2026-11-01 10:25:00', '2026-11-01 09:00:00'),
(7, 9, 'Chloe Cakes and Treats', 'orders@chloecakes.test', '09181230008', 'Cagayan de Oro City', 'Custom cakes, dessert tables, and party favors.', 'approved', 1, '2026-11-01 10:30:00', '2026-11-01 09:00:00'),
(8, 10, 'Lucas Party Rentals', 'rentals@lucasparty.test', '09181230009', 'Cagayan de Oro City', 'Tables, chairs, tents, and party essentials.', 'approved', 1, '2026-11-01 10:35:00', '2026-11-01 09:00:00'),
(9, 11, 'Amara Beauty Team', 'bookings@amarabeauty.test', '09181230010', 'Cagayan de Oro City', 'Hair and makeup services for events and weddings.', 'approved', 1, '2026-11-01 10:40:00', '2026-11-01 09:00:00'),
(10, 12, 'Daniel Music Collective', 'hello@danielmusic.test', '09181230011', 'Cagayan de Oro City', 'Live acoustic music and event entertainment.', 'approved', 1, '2026-11-01 10:45:00', '2026-11-01 09:00:00');

-- =========================================================
-- 5. LISTING CATEGORIES
-- =========================================================
INSERT INTO LISTING_CATEGORY (category_id, category_name, description) VALUES
(1, 'Venues', 'Event halls, gardens, restaurants, and private spaces.'),
(2, 'Catering', 'Food and beverage packages for gatherings.'),
(3, 'Photography', 'Event photography and videography services.'),
(4, 'Decor and Styling', 'Backdrops, styling, flowers, and event design.'),
(5, 'Cakes and Desserts', 'Celebration cakes, dessert tables, and sweets.'),
(6, 'Music and Entertainment', 'Live performers, hosts, and entertainment.'),
(7, 'Lights and Sound', 'Audio systems, microphones, and lighting.'),
(8, 'Party Rentals', 'Tables, chairs, tents, and event equipment.'),
(9, 'Beauty Services', 'Hair and makeup for celebrants and guests.'),
(10, 'Coordination', 'Planning, coordination, and on-the-day management.');

-- =========================================================
-- 6. LISTINGS (40 total; 4 per provider)
-- =========================================================
INSERT INTO LISTING
(listing_id, provider_id, category_id, listing_name, description, price,
 pricing_type, location, listing_status, moderated_by_admin_id,
 moderation_date, created_at)
VALUES
(1, 1, 10, 'Full Event Coordination', 'Planning support and on-the-day coordination for private events.', 18000.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:00:00', '2026-11-01 10:00:00'),
(2, 1, 4, 'Minimalist Birthday Styling', 'Clean, modern birthday backdrop with coordinated table styling.', 8500.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:00:00', '2026-11-01 10:00:00'),
(3, 1, 10, 'Intimate Dinner Setup', 'Romantic table setup for anniversaries and intimate dinners.', 4500.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:00:00', '2026-11-01 10:00:00'),
(4, 1, 4, 'Baby Shower Theme Styling', 'Pastel themed baby shower decorations and photo area.', 9500.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:00:00', '2026-11-01 10:00:00'),
(5, 2, 2, 'Classic Filipino Buffet', 'Filipino buffet selection suitable for family celebrations.', 450.00, 'per_guest', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:05:00', '2026-11-01 10:05:00'),
(6, 2, 2, 'Premium Celebration Buffet', 'Expanded buffet menu with dessert and beverage station.', 650.00, 'per_guest', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:05:00', '2026-11-01 10:05:00'),
(7, 2, 2, 'Cocktail Food Package', 'Assorted bite-sized food selections for evening events.', 380.00, 'per_guest', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:05:00', '2026-11-01 10:05:00'),
(8, 2, 2, 'Simple Party Food Trays', 'Assorted food trays for small home celebrations.', 3200.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:05:00', '2026-11-01 10:05:00'),
(9, 3, 4, 'Romantic Rose Arrangement', 'Fresh rose centerpiece arrangement for special dinners.', 2800.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:10:00', '2026-11-01 10:10:00'),
(10, 3, 4, 'Wedding Ceremony Florals', 'Coordinated floral pieces for an intimate wedding ceremony.', 15000.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:10:00', '2026-11-01 10:10:00'),
(11, 3, 4, 'Birthday Flower Wall', 'Fresh and faux floral wall installation for photo opportunities.', 7800.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:10:00', '2026-11-01 10:10:00'),
(12, 3, 4, 'Bridal Bouquet', 'Custom bridal bouquet using seasonal flowers.', 3500.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:10:00', '2026-11-01 10:10:00'),
(13, 4, 3, 'Essential Event Photography', 'Two-hour photo coverage with edited digital images.', 6500.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:15:00', '2026-11-01 10:15:00'),
(14, 4, 3, 'Wedding Photo Coverage', 'Full-day wedding photography with edited gallery.', 22000.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:15:00', '2026-11-01 10:15:00'),
(15, 4, 3, 'Birthday Highlight Video', 'Short edited highlight video for birthday celebrations.', 9000.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:15:00', '2026-11-01 10:15:00'),
(16, 4, 3, 'Prenup Photo Session', 'Outdoor or studio couple photo session.', 8500.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:15:00', '2026-11-01 10:15:00'),
(17, 5, 1, 'Intimate Function Room', 'Air-conditioned private room for small celebrations.', 8000.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:20:00', '2026-11-01 10:20:00'),
(18, 5, 1, 'Garden Event Space', 'Open-air garden venue for birthdays and intimate weddings.', 18000.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:20:00', '2026-11-01 10:20:00'),
(19, 5, 1, 'Private Anniversary Dining Area', 'Reserved private dining area for couples and families.', 5000.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:20:00', '2026-11-01 10:20:00'),
(20, 5, 1, 'Small Conference and Party Hall', 'Flexible indoor hall with basic tables and chairs.', 12000.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:20:00', '2026-11-01 10:20:00'),
(21, 6, 7, 'Basic Sound System', 'Speakers and wireless microphone for small gatherings.', 3500.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:25:00', '2026-11-01 10:25:00'),
(22, 6, 7, 'Stage Lighting Package', 'LED lighting package for a small event stage.', 5500.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:25:00', '2026-11-01 10:25:00'),
(23, 6, 7, 'Karaoke and Audio Setup', 'Karaoke system with speakers and microphones.', 2800.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:25:00', '2026-11-01 10:25:00'),
(24, 6, 7, 'Complete Sound and Lights', 'Combined sound, microphone, and lighting package.', 9500.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:25:00', '2026-11-01 10:25:00'),
(25, 7, 5, 'Custom Birthday Cake', 'Custom-designed cake with celebrant name and theme.', 1800.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:30:00', '2026-11-01 10:30:00'),
(26, 7, 5, 'Wedding Cake Package', 'Tiered celebration cake with simple floral detailing.', 8500.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:30:00', '2026-11-01 10:30:00'),
(27, 7, 5, 'Dessert Table for 30', 'Assorted dessert table package for approximately 30 guests.', 6500.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:30:00', '2026-11-01 10:30:00'),
(28, 7, 5, 'Cupcake Party Set', 'Themed cupcakes for birthdays and baby showers.', 150.00, 'per_guest', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:30:00', '2026-11-01 10:30:00'),
(29, 8, 8, 'Banquet Table and Chair Set', 'Tables and chairs for a small-to-medium gathering.', 2500.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:35:00', '2026-11-01 10:35:00'),
(30, 8, 8, 'Outdoor Tent Rental', 'Weather-cover tent rental for outdoor events.', 4500.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:35:00', '2026-11-01 10:35:00'),
(31, 8, 8, 'Complete Party Furniture', 'Tables, chairs, and basic linens for private parties.', 6000.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:35:00', '2026-11-01 10:35:00'),
(32, 8, 8, 'Cocktail Table Rental', 'High cocktail tables for receptions and networking events.', 450.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:35:00', '2026-11-01 10:35:00'),
(33, 9, 9, 'Event Makeup Service', 'Professional makeup application for event guests.', 1800.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:40:00', '2026-11-01 10:40:00'),
(34, 9, 9, 'Bridal Hair and Makeup', 'Bridal hair styling and makeup service.', 6500.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:40:00', '2026-11-01 10:40:00'),
(35, 9, 9, 'Debut Hair and Makeup', 'Hair and makeup package for debut celebrants.', 3500.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:40:00', '2026-11-01 10:40:00'),
(36, 9, 9, 'Group Makeup Package', 'Makeup service for a group of five or more.', 1500.00, 'per_guest', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:40:00', '2026-11-01 10:40:00'),
(37, 10, 6, 'Acoustic Duo Performance', 'Live acoustic duo for dinners and private celebrations.', 7000.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:45:00', '2026-11-01 10:45:00'),
(38, 10, 6, 'Solo Acoustic Performer', 'Solo singer with acoustic guitar for intimate events.', 4000.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:45:00', '2026-11-01 10:45:00'),
(39, 10, 6, 'Reception Music Set', 'Live music set for wedding and reception programs.', 8500.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:45:00', '2026-11-01 10:45:00'),
(40, 10, 6, 'Birthday Party Entertainment', 'Live music entertainment for birthday celebrations.', 6000.00, 'fixed', 'Cagayan de Oro City', 'active', 1, '2026-11-01 11:45:00', '2026-11-01 10:45:00');

-- =========================================================
-- 7. EVENT TYPES
-- =========================================================
INSERT INTO EVENT_TYPE (event_type_id, type_name, description) VALUES
(1, 'Wedding', 'Wedding ceremonies and receptions.'),
(2, 'Birthday', 'Birthday parties and milestone celebrations.'),
(3, 'Anniversary', 'Anniversary celebrations and romantic occasions.'),
(4, 'Baby Shower', 'Celebrations welcoming a new baby.'),
(5, 'Debut', 'Eighteenth birthday celebrations.'),
(6, 'Corporate Event', 'Company gatherings and professional events.'),
(7, 'Family Gathering', 'Reunions and family celebrations.'),
(8, 'Private Dinner', 'Intimate dinners and special date celebrations.');

-- =========================================================
-- 8. JOHN'S EVENTS
-- Dates are in the future relative to the demo dataset date.
-- =========================================================
INSERT INTO `EVENT`
(event_id, customer_user_id, event_type_id, event_name, event_description,
 event_date, event_location, guest_count, event_status)
VALUES
(1, 1, 3, 'John and Emma Anniversary Dinner', 'An intimate anniversary dinner with flowers and acoustic music.', '2026-11-02', 'Cagayan de Oro City', 2, 'completed'),
(2, 1, 2, 'John Birthday Celebration', 'A simple birthday celebration with family and friends.', '2027-01-18', 'Cagayan de Oro City', 35, 'booked'),
(3, 1, 4, 'Welcome Baby Celebration', 'A pastel-themed baby shower for close family and friends.', '2027-02-07', 'Cagayan de Oro City', 30, 'planning'),
(4, 1, 7, 'Appleseed Family Reunion', 'A family gathering with buffet catering and outdoor seating.', '2027-03-21', 'Cagayan de Oro City', 50, 'planning'),
(5, 1, 8, 'Valentine Private Dinner', 'A private dinner setup for two.', '2027-02-14', 'Cagayan de Oro City', 2, 'planning');

-- =========================================================
-- 9. BOOKINGS
-- =========================================================
INSERT INTO BOOKING
(booking_id, event_id, listing_id, booking_date, start_time, end_time,
 agreed_price, booking_notes, booking_status)
VALUES
(1, 1, 3, '2026-11-02', '18:00:00', '21:00:00', 4500.00, 'Please prepare a romantic table setup.', 'confirmed'),
(2, 1, 9, '2026-11-02', NULL, NULL, 2800.00, 'Red and white rose centerpiece.', 'confirmed'),
(3, 1, 38, '2026-11-02', '19:00:00', '20:30:00', 4000.00, 'Acoustic music during dinner.', 'confirmed'),
(4, 2, 2, '2026-11-03', NULL, NULL, 8500.00, 'Blue and silver birthday theme.', 'confirmed'),
(5, 2, 5, '2026-11-03', NULL, NULL, 15750.00, 'Filipino buffet for 35 guests.', 'confirmed'),
(6, 2, 13, '2026-11-03', '16:00:00', '18:00:00', 6500.00, 'Two-hour photo coverage.', 'pending'),
(7, 3, 4, '2026-11-03', NULL, NULL, 9500.00, 'Pastel baby shower styling.', 'pending'),
(8, 3, 27, '2026-11-03', NULL, NULL, 6500.00, 'Dessert table for approximately 30 guests.', 'pending'),
(9, 4, 6, '2026-11-03', NULL, NULL, 32500.00, 'Premium buffet for 50 guests.', 'pending'),
(10, 4, 30, '2026-11-03', NULL, NULL, 4500.00, 'Outdoor tent rental.', 'pending'),
(11, 5, 19, '2026-11-03', '18:00:00', '21:00:00', 5000.00, 'Quiet private dining area for two.', 'pending'),
(12, 5, 1, '2026-11-03', NULL, NULL, 18000.00, 'Coordination assistance for the dinner.', 'pending');

-- =========================================================
-- 10. PAYMENTS
-- =========================================================
INSERT INTO PAYMENT
(payment_id, booking_id, amount, payment_date, payment_method,
 payment_status, reference_number)
VALUES
(1, 1, 4500.00, '2026-11-03 10:00:00', 'GCash', 'paid', 'EVT-PAY-0001'),
(2, 2, 1400.00, '2026-11-03 10:05:00', 'GCash', 'paid', 'EVT-PAY-0002'),
(3, 2, 1400.00, NULL, 'GCash', 'pending', 'EVT-PAY-0003'),
(4, 3, 4000.00, NULL, 'Bank Transfer', 'pending', 'EVT-PAY-0004'),
(5, 4, 3000.00, '2026-11-03 11:00:00', 'GCash', 'paid', 'EVT-PAY-0005'),
(6, 5, 5000.00, NULL, 'Bank Transfer', 'pending', 'EVT-PAY-0006'),
(7, 6, 6500.00, NULL, 'GCash', 'pending', 'EVT-PAY-0007'),
(8, 7, 2500.00, NULL, 'GCash', 'pending', 'EVT-PAY-0008');

-- =========================================================
-- 11. REVIEWS
-- Only completed bookings should normally receive reviews.
-- These sample reviews are attached to completed demo bookings.
-- =========================================================
UPDATE BOOKING SET booking_status = 'completed' WHERE booking_id IN (1, 2);
UPDATE `EVENT` SET event_status = 'completed' WHERE event_id = 1;

INSERT INTO REVIEW
(review_id, booking_id, customer_user_id, rating, comment, created_at)
VALUES
(1, 1, 1, 5, 'Beautiful setup and very accommodating service.', '2026-11-04 09:00:00'),
(2, 2, 1, 5, 'The flowers were fresh and arranged beautifully.', '2026-11-04 09:10:00');

-- =========================================================
-- 14. FAVORITES
-- =========================================================
INSERT INTO FAVORITE (user_id, listing_id) VALUES
(1, 1),
(1, 5),
(1, 9),
(1, 13),
(1, 17),
(1, 25),
(1, 37);

-- =========================================================
-- 15. NOTIFICATIONS
-- =========================================================
INSERT INTO NOTIFICATION
(notification_id, user_id, title, message, notification_type, is_read, created_at)
VALUES
(1, 1, 'Booking confirmed', 'Your intimate dinner setup booking has been confirmed.', 'booking', FALSE, '2026-11-03 10:00:00'),
(2, 1, 'Payment received', 'Your payment for the intimate dinner setup has been recorded.', 'payment', FALSE, '2026-11-03 10:05:00'),
(3, 1, 'New booking request', 'Your photography booking request is awaiting provider confirmation.', 'booking', FALSE, '2026-11-03 11:00:00'),
(4, 1, 'Event reminder', 'Your anniversary dinner is coming up on December 12, 2026.', 'event', FALSE, '2026-11-04 08:00:00'),
(5, 3, 'New booking', 'John Appleseed booked your intimate dinner setup.', 'booking', FALSE, '2026-11-03 09:00:00'),
(6, 4, 'New booking', 'John Appleseed booked your catering package.', 'booking', FALSE, '2026-11-03 09:05:00'),
(7, 2, 'Provider approved', 'Mia Events Studio has been approved.', 'admin', TRUE, '2026-11-01 10:00:00'),
(8, 1, 'Welcome to Salo', 'Your customer account is ready. Start planning your next celebration.', 'system', TRUE, '2026-11-01 09:00:00');

-- =========================================================
-- 16. ADMIN ACTIVITY LOG
-- =========================================================
INSERT INTO ADMIN_ACTIVITY_LOG
(activity_id, admin_id, action, target_type, target_id, details, created_at)
VALUES
(1, 1, 'APPROVE_PROVIDER', 'PROVIDER', 1, 'Approved Mia Events Studio registration.', '2026-11-01 10:00:00'),
(2, 1, 'APPROVE_PROVIDER', 'PROVIDER', 2, 'Approved Cruz Catering Co. registration.', '2026-11-01 10:05:00'),
(3, 1, 'APPROVE_PROVIDER', 'PROVIDER', 3, 'Approved Sofia Blooms registration.', '2026-11-01 10:10:00'),
(4, 1, 'APPROVE_PROVIDER', 'PROVIDER', 4, 'Approved Noah Photo and Film registration.', '2026-11-01 10:15:00'),
(5, 1, 'APPROVE_PROVIDER', 'PROVIDER', 5, 'Approved Bella Venue Spaces registration.', '2026-11-01 10:20:00'),
(6, 1, 'APPROVE_PROVIDER', 'PROVIDER', 6, 'Approved Ethan Sound and Lights registration.', '2026-11-01 10:25:00'),
(7, 1, 'APPROVE_PROVIDER', 'PROVIDER', 7, 'Approved Chloe Cakes and Treats registration.', '2026-11-01 10:30:00'),
(8, 1, 'APPROVE_PROVIDER', 'PROVIDER', 8, 'Approved Lucas Party Rentals registration.', '2026-11-01 10:35:00'),
(9, 1, 'APPROVE_PROVIDER', 'PROVIDER', 9, 'Approved Amara Beauty Team registration.', '2026-11-01 10:40:00'),
(10, 1, 'APPROVE_PROVIDER', 'PROVIDER', 10, 'Approved Daniel Music Collective registration.', '2026-11-01 10:45:00');

-- =========================================================
-- QUICK VERIFICATION
-- =========================================================
SELECT 'USER' AS table_name, COUNT(*) AS total FROM `USER` WHERE user_id BETWEEN 1 AND 12
UNION ALL SELECT 'ACCOUNT', COUNT(*) FROM ACCOUNT WHERE account_id BETWEEN 1 AND 12
UNION ALL SELECT 'PROVIDER', COUNT(*) FROM PROVIDER WHERE provider_id BETWEEN 1 AND 10
UNION ALL SELECT 'LISTING_CATEGORY', COUNT(*) FROM LISTING_CATEGORY WHERE category_id BETWEEN 1 AND 10
UNION ALL SELECT 'LISTING', COUNT(*) FROM LISTING WHERE listing_id BETWEEN 1 AND 40
UNION ALL SELECT 'EVENT_TYPE', COUNT(*) FROM EVENT_TYPE WHERE event_type_id BETWEEN 1 AND 8
UNION ALL SELECT 'EVENT', COUNT(*) FROM `EVENT` WHERE event_id BETWEEN 1 AND 5
UNION ALL SELECT 'BOOKING', COUNT(*) FROM BOOKING WHERE booking_id BETWEEN 1 AND 12
UNION ALL SELECT 'PAYMENT', COUNT(*) FROM PAYMENT WHERE payment_id BETWEEN 1 AND 8
UNION ALL SELECT 'REVIEW', COUNT(*) FROM REVIEW WHERE review_id BETWEEN 1 AND 5
UNION ALL SELECT 'NOTIFICATION', COUNT(*) FROM NOTIFICATION WHERE notification_id BETWEEN 1 AND 15
UNION ALL SELECT 'ADMIN_ACTIVITY_LOG', COUNT(*) FROM ADMIN_ACTIVITY_LOG WHERE activity_id BETWEEN 1 AND 10;
