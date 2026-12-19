-- 008: databases that already had photos before 007 were set up with bin/seed-images.php (or an admin added
-- photos): mark the starter photos as loaded so the installer leaves them alone. A new database has no photos yet.
INSERT IGNORE INTO setup_steps (step)
SELECT 'starter-photos' FROM DUAL WHERE EXISTS (SELECT 1 FROM images);
