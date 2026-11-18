-- Artius Transfer: MariaDB accounts. Run once as the DB root user; replace the passwords.
-- Firm databases are named tenant<code> (config/tenancy.php prefix). In GRANT names
-- "_" and "%" are wildcards, so artius\_central is escaped and tenant% matches all firm DBs.

-- 1) Daily API account: data only. Cannot create, alter or drop anything.
CREATE USER IF NOT EXISTS 'artius_app'@'localhost' IDENTIFIED BY 'REPLACE_WITH_APP_PASSWORD';
GRANT SELECT, INSERT, UPDATE, DELETE ON `artius\_central`.* TO 'artius_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON `tenant%`.*          TO 'artius_app'@'localhost';

-- 2) Admin account: migrations, firm onboarding (CREATE DATABASE) and firm removal (DROP).
--    Used only through the mysql_admin connection (DB_ADMIN_CONNECTION=mysql_admin).
CREATE USER IF NOT EXISTS 'artius_admin'@'localhost' IDENTIFIED BY 'REPLACE_WITH_ADMIN_PASSWORD';
GRANT ALL PRIVILEGES ON `artius\_central`.* TO 'artius_admin'@'localhost';
GRANT ALL PRIVILEGES ON `tenant%`.*          TO 'artius_admin'@'localhost';
-- scratch databases of scripts/restore-test.sh
GRANT ALL PRIVILEGES ON `restoretest\_%`.*  TO 'artius_admin'@'localhost';

-- 3) Backup account (scripts/backup.sh): read + dump metadata only.
CREATE USER IF NOT EXISTS 'artius_backup'@'localhost' IDENTIFIED BY 'REPLACE_WITH_BACKUP_PASSWORD';
GRANT SELECT, SHOW VIEW, TRIGGER, LOCK TABLES ON `artius\_central`.* TO 'artius_backup'@'localhost';
GRANT SELECT, SHOW VIEW, TRIGGER, LOCK TABLES ON `tenant%`.*          TO 'artius_backup'@'localhost';
GRANT PROCESS ON *.* TO 'artius_backup'@'localhost';

FLUSH PRIVILEGES;
