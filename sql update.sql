-- Step 1: Remove previous member_no column from members table (if it exists)
ALTER TABLE members
DROP COLUMN IF EXISTS member_no;

-- Step 2: Drop the previous unique constraint (if it exists)
ALTER TABLE members
DROP CONSTRAINT IF EXISTS unique_member_no_per_group;

-- Step 3: Create member_numbers table
CREATE TABLE member_numbers (
    member_id INT NOT NULL,
    group_id INT NOT NULL,
    member_no INT NOT NULL,
    PRIMARY KEY (member_id),
    FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE,
    FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE CASCADE,
    CONSTRAINT unique_member_no_per_group UNIQUE (group_id, member_no)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Step 4: Populate member_numbers for existing members
INSERT INTO member_numbers (member_id, group_id, member_no)
SELECT 
    id,
    group_id,
    ROW_NUMBER() OVER (PARTITION BY group_id ORDER BY id) AS member_no
FROM members;

-- Step 5: Verify no duplicates
SELECT group_id, member_no, COUNT(*) as count
FROM member_numbers
GROUP BY group_id, member_no
HAVING count > 1;
-- Should return no rows if successful