-- Modifying the next_meeting table to include venue, time, and officer fields
ALTER TABLE `next_meeting`
    ADD COLUMN `venue` VARCHAR(255) NOT NULL DEFAULT '' AFTER `meeting_date`,
    ADD COLUMN `time` TIME NOT NULL DEFAULT '00:00:00' AFTER `venue`,
    MODIFY COLUMN `user_id` INT(11) NOT NULL COMMENT 'Officer responsible for the meeting';

-- Update existing records to set default values for new columns
UPDATE `next_meeting` 
SET 
    `venue` = 'Default Venue',
    `time` = '09:00:00'
WHERE 
    `venue` = '' OR `time` = '00:00:00';