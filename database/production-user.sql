-- ---------------------------------------------------------------------
-- The live server's database users (T23). Run once, as the database
-- administrator, after replacing the two passwords:
--
--   mysql -u root -p < database/production-user.sql
--
-- kuvendi_app     the portal itself: it reads and writes rows, nothing else.
--                 It cannot create, change or drop tables, so a bug or an
--                 attack through the portal can never change the schema.
-- kuvendi_backup  database/backup.php: it only reads, for the nightly copy.
--
-- Schema changes (database/migrations/ after launch) and restoring a backup
-- are done by the database administrator, never by these two.
-- ---------------------------------------------------------------------

CREATE USER IF NOT EXISTS 'kuvendi_app'@'localhost' IDENTIFIED BY 'NDRYSHOJENI-KETE-FJALEKALIM';
GRANT SELECT, INSERT, UPDATE, DELETE ON kuvendi_lms.* TO 'kuvendi_app'@'localhost';

CREATE USER IF NOT EXISTS 'kuvendi_backup'@'localhost' IDENTIFIED BY 'NDRYSHOJENI-EDHE-KETE';
GRANT SELECT, SHOW VIEW, TRIGGER, LOCK TABLES ON kuvendi_lms.* TO 'kuvendi_backup'@'localhost';

FLUSH PRIVILEGES;
