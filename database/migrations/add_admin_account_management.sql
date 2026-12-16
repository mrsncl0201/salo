USE salo;

ALTER TABLE ADMIN
    ADD COLUMN admin_level ENUM('admin', 'superadmin') NOT NULL DEFAULT 'admin'
    AFTER user_id;

UPDATE ADMIN a
INNER JOIN `USER` u ON u.user_id = a.user_id
INNER JOIN ACCOUNT ac ON ac.user_id = u.user_id
SET a.admin_level = 'superadmin'
WHERE ac.email = 'admin@salo.test'
  AND ac.role = 'admin'
  AND u.first_name = 'Avery'
  AND u.last_name = 'Santos';

UPDATE ACCOUNT
SET password_hash = '$2y$10$pQJ2JZ3vVtAOTWiuavxGUe98hvh6QJxe1ccAuPMMSuRUU1lmyUcTW'
WHERE email = 'admin@salo.test'
  AND role = 'admin'
  AND password_hash = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2ibb8rQp2';
