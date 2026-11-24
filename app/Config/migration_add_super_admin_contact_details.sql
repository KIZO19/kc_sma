SET @add_telephone_contact = IF(
    EXISTS(
        SELECT 1
        FROM information_schema.columns
        WHERE table_schema = DATABASE()
          AND table_name = 'utilisateurs'
          AND column_name = 'telephone_contact'
    ),
    'SELECT 1',
    'ALTER TABLE utilisateurs ADD COLUMN telephone_contact VARCHAR(30) NULL AFTER identifiant'
);
PREPARE add_telephone_contact FROM @add_telephone_contact;
EXECUTE add_telephone_contact;
DEALLOCATE PREPARE add_telephone_contact;

SET @add_email_contact = IF(
    EXISTS(
        SELECT 1
        FROM information_schema.columns
        WHERE table_schema = DATABASE()
          AND table_name = 'utilisateurs'
          AND column_name = 'email_contact'
    ),
    'SELECT 1',
    'ALTER TABLE utilisateurs ADD COLUMN email_contact VARCHAR(255) NULL AFTER telephone_contact'
);
PREPARE add_email_contact FROM @add_email_contact;
EXECUTE add_email_contact;
DEALLOCATE PREPARE add_email_contact;

UPDATE utilisateurs
SET telephone_contact = COALESCE(NULLIF(TRIM(telephone_contact), ''), '+243977342942'),
    email_contact = COALESCE(NULLIF(TRIM(email_contact), ''), 'johkizo19@gmail.com')
WHERE id = (
    SELECT id
    FROM (
        SELECT id
        FROM utilisateurs
        WHERE role = 'super_admin' AND statut = 'Actif'
        ORDER BY id ASC
        LIMIT 1
    ) AS primary_super_admin
);
