-- Modify user_id column (safe to run even if already correct)
ALTER TABLE `next_meeting`
    MODIFY COLUMN `user_id` INT(11) NOT NULL COMMENT 'Officer responsible for the meeting';

-- Check if venue exists before modifying or adding
SET @venue_exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS 
                     WHERE TABLE_NAME = 'next_meeting' AND COLUMN_NAME = 'venue');
SET @sql = IF(@venue_exists, 
              'ALTER TABLE `next_meeting` MODIFY COLUMN `venue` VARCHAR(255) NOT NULL DEFAULT \'\' AFTER `meeting_date`;',
              'ALTER TABLE `next_meeting` ADD COLUMN `venue` VARCHAR(255) NOT NULL DEFAULT \'\' AFTER `meeting_date`;');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Check if time exists before modifying or adding
SET @time_exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS 
                    WHERE TABLE_NAME = 'next_meeting' AND COLUMN_NAME = 'time');
SET @sql = IF(@time_exists, 
              'ALTER TABLE `next_meeting` MODIFY COLUMN `time` VARCHAR(255) NOT NULL DEFAULT \'\' AFTER `venue`;',
              'ALTER TABLE `next_meeting` ADD COLUMN `time` VARCHAR(255) NOT NULL DEFAULT \'\' AFTER `venue`;');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;