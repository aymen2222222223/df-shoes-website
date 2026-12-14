<?php
declare(strict_types=1);

function registrationTableExists(PDO $pdo, string $table): bool
{
    $statement = $pdo->prepare(
        'SELECT 1 FROM information_schema.tables
         WHERE table_schema = DATABASE() AND table_name = :table LIMIT 1'
    );
    $statement->execute(['table' => $table]);

    return $statement->fetchColumn() !== false;
}

function registrationColumnExists(PDO $pdo, string $table, string $column): bool
{
    $statement = $pdo->prepare(
        'SELECT 1 FROM information_schema.columns
         WHERE table_schema = DATABASE() AND table_name = :table AND column_name = :column
         LIMIT 1'
    );
    $statement->execute(['table' => $table, 'column' => $column]);

    return $statement->fetchColumn() !== false;
}

function ensureRegistrationDetailsColumns(PDO $pdo, string $table): void
{
    $legacyColumns = [
        'medicalConditions' => 'medical_conditions',
        'parentsStatus' => 'parents_status',
        'emergencyContacts' => 'emergency_contacts',
        'guardianSignatureData' => 'guardian_signature',
    ];

    foreach ($legacyColumns as $legacyColumn => $newColumn) {
        if (registrationColumnExists($pdo, $table, $legacyColumn)) {
            if (registrationColumnExists($pdo, $table, $newColumn)) {
                throw new RuntimeException(
                    'Both legacy and normalized columns exist in ' . $table . '.'
                );
            }
            $quotedTable = '`' . str_replace('`', '``', $table) . '`';
            $quotedLegacyColumn = '`' . str_replace('`', '``', $legacyColumn) . '`';
            $quotedNewColumn = '`' . str_replace('`', '``', $newColumn) . '`';
            $definition = match ($newColumn) {
                'medical_conditions', 'emergency_contacts' => 'TEXT NULL',
                'parents_status' => 'VARCHAR(20) NULL',
                'guardian_signature' => 'MEDIUMBLOB NULL',
            };
            $pdo->exec(
                'ALTER TABLE ' . $quotedTable . ' CHANGE COLUMN ' . $quotedLegacyColumn . ' ' .
                $quotedNewColumn . ' ' . $definition
            );
        }
    }

    $columns = [
        'medical_conditions' => 'TEXT NULL',
        'parents_status' => 'VARCHAR(20) NULL',
        'emergency_contacts' => 'TEXT NULL',
        'guardian_signature' => 'MEDIUMBLOB NULL',
    ];

    foreach ($columns as $column => $definition) {
        if (!registrationColumnExists($pdo, $table, $column)) {
            $pdo->exec(
                'ALTER TABLE `' . str_replace('`', '``', $table) . '` ' .
                'ADD COLUMN `' . str_replace('`', '``', $column) . '` ' . $definition
            );
        }
    }
}

function registrationDatabase(): PDO
{
    $hostValue = getenv('REGISTRATION_DB_HOST');
    $nameValue = getenv('REGISTRATION_DB_NAME');
    $userValue = getenv('REGISTRATION_DB_USER');
    $passwordValue = getenv('REGISTRATION_DB_PASSWORD');

    $host = is_string($hostValue) && trim($hostValue) !== '' ? trim($hostValue) : '127.0.0.1';
    $name = is_string($nameValue) && trim($nameValue) !== '' ? trim($nameValue) : 'child_registration';
    $user = is_string($userValue) && trim($userValue) !== '' ? trim($userValue) : 'root';
    $password = is_string($passwordValue) ? $passwordValue : '';

    if (!preg_match('/\A[A-Za-z0-9_]+\z/', $name)) {
        throw new RuntimeException('Invalid registration database name.');
    }

    $server = new PDO(
        'mysql:host=' . $host . ';charset=utf8mb4',
        $user,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
    $server->exec(
        'CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '``', $name) . '` ' .
        'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
    );

    $pdo = new PDO(
        'mysql:host=' . $host . ';dbname=' . $name . ';charset=utf8mb4',
        $user,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    $legacyChildTableMoved = false;
    if (registrationTableExists($pdo, 'child_registrations')) {
        if (registrationTableExists($pdo, 'child_details') ||
            registrationTableExists($pdo, 'student_details')) {
            throw new RuntimeException('Legacy child registration data needs to be merged before continuing.');
        }
        $pdo->exec('RENAME TABLE child_registrations TO child_details');
        $legacyChildTableMoved = true;
    }

    foreach ([
        ['child_name', 'student_name', 'VARCHAR(255) NOT NULL'],
        ['child_photo_path', 'student_photo_path', 'VARCHAR(255) NOT NULL'],
        ['child_health', 'student_health', 'VARCHAR(32) NULL'],
    ] as [$oldColumn, $newColumn, $definition]) {
        if (registrationColumnExists($pdo, 'student_details', $oldColumn)) {
            if (registrationColumnExists($pdo, 'student_details', $newColumn)) {
                throw new RuntimeException('Both legacy and student columns exist in student_details.');
            }
            $pdo->exec(
                'ALTER TABLE student_details CHANGE COLUMN `' . $oldColumn . '` `' .
                $newColumn . '` ' . $definition
            );
        }
    }

    if (registrationColumnExists($pdo, 'student_pledges', 'child_name')) {
        if (registrationColumnExists($pdo, 'student_pledges', 'student_name')) {
            throw new RuntimeException('Both legacy and student name columns exist in student_pledges.');
        }
        $pdo->exec(
            'ALTER TABLE student_pledges CHANGE COLUMN child_name student_name VARCHAR(255) NOT NULL'
        );
    }

    if (registrationColumnExists($pdo, 'student_registrations', 'child_registration_id') &&
        $legacyChildTableMoved) {
        if (registrationTableExists($pdo, 'legacy_child_student_registrations')) {
            throw new RuntimeException('Legacy child account index already exists and needs to be merged.');
        }
        $pdo->exec(
            'RENAME TABLE student_registrations TO legacy_child_student_registrations'
        );
    } elseif (registrationColumnExists($pdo, 'student_registrations', 'child_registration_id')) {
        if (registrationColumnExists($pdo, 'student_registrations', 'student_detail_id')) {
            throw new RuntimeException('Both legacy and student registration keys exist in student_registrations.');
        }
        $foreignKeyStatement = $pdo->prepare(
            'SELECT constraint_name
             FROM information_schema.key_column_usage
             WHERE table_schema = DATABASE()
               AND table_name = :table
               AND column_name = :column
               AND referenced_table_name IS NOT NULL
             LIMIT 1'
        );
        $foreignKeyStatement->execute([
            'table' => 'student_registrations',
            'column' => 'child_registration_id',
        ]);
        $foreignKeyName = $foreignKeyStatement->fetchColumn();
        if (is_string($foreignKeyName)) {
            $quotedForeignKeyName = '`' . str_replace('`', '``', $foreignKeyName) . '`';
            $pdo->exec('ALTER TABLE student_registrations DROP FOREIGN KEY ' . $quotedForeignKeyName);
        }
        $pdo->exec(
            'ALTER TABLE student_registrations
             CHANGE COLUMN child_registration_id student_detail_id BIGINT UNSIGNED NOT NULL'
        );
        $pdo->exec(
            'ALTER TABLE student_registrations
             ADD CONSTRAINT fk_student_registration_detail
             FOREIGN KEY (student_detail_id) REFERENCES student_details(id) ON DELETE CASCADE'
        );
    }

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS child_details (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            guardian_name VARCHAR(255) NOT NULL,
            email VARCHAR(254) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            phone VARCHAR(50) NOT NULL,
            address VARCHAR(500) NOT NULL,
            child_name VARCHAR(255) NOT NULL,
            birth_date DATE NOT NULL,
            wilaya CHAR(2) NOT NULL,
            gender VARCHAR(10) NOT NULL,
            child_photo_path VARCHAR(255) NOT NULL,
            birth_certificate_path VARCHAR(255) NOT NULL,
            father_name VARCHAR(255) NOT NULL,
            mother_name VARCHAR(255) NOT NULL,
            child_health VARCHAR(32) NULL,
            medical_conditions TEXT NULL,
            parents_status VARCHAR(20) NULL,
            emergency_contacts TEXT NULL,
            guardian_signature MEDIUMBLOB NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS student_details (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            guardian_name VARCHAR(255) NOT NULL,
            email VARCHAR(254) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            phone VARCHAR(50) NOT NULL,
            address VARCHAR(500) NOT NULL,
            student_name VARCHAR(255) NOT NULL,
            birth_date DATE NOT NULL,
            wilaya CHAR(2) NOT NULL,
            gender VARCHAR(10) NOT NULL,
            student_photo_path VARCHAR(255) NOT NULL,
            birth_certificate_path VARCHAR(255) NOT NULL,
            father_name VARCHAR(255) NOT NULL,
            mother_name VARCHAR(255) NOT NULL,
            student_health VARCHAR(32) NULL,
            medical_conditions TEXT NULL,
            parents_status VARCHAR(20) NULL,
            emergency_contacts TEXT NULL,
            guardian_signature MEDIUMBLOB NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS student_registrations (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            student_detail_id BIGINT UNSIGNED NOT NULL,
            student_name VARCHAR(255) NOT NULL,
            email VARCHAR(254) NOT NULL,
            registered_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_student_registration_detail (student_detail_id),
            UNIQUE KEY uq_student_registration_email (email),
            CONSTRAINT fk_student_registration_detail
                FOREIGN KEY (student_detail_id)
                REFERENCES student_details(id)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS staff_users (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            full_name VARCHAR(255) NOT NULL,
            email VARCHAR(254) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            role ENUM('admin', 'teacher') NOT NULL DEFAULT 'teacher',
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS academic_results (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            student_detail_id BIGINT UNSIGNED NULL,
            child_detail_id BIGINT UNSIGNED NULL,
            staff_user_id BIGINT UNSIGNED NOT NULL,
            subject VARCHAR(120) NOT NULL,
            evaluation ENUM('excellent', 'very_good', 'good', 'average', 'needs_follow_up') NOT NULL,
            notes TEXT NULL,
            term ENUM('first', 'second', 'third') NOT NULL,
            school_year CHAR(9) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_academic_results_student (student_detail_id),
            KEY idx_academic_results_child (child_detail_id),
            CONSTRAINT fk_academic_result_student
                FOREIGN KEY (student_detail_id) REFERENCES student_details(id) ON DELETE CASCADE,
            CONSTRAINT fk_academic_result_child
                FOREIGN KEY (child_detail_id) REFERENCES child_details(id) ON DELETE CASCADE,
            CONSTRAINT fk_academic_result_staff
                FOREIGN KEY (staff_user_id) REFERENCES staff_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    ensureRegistrationDetailsColumns($pdo, 'child_details');
    ensureRegistrationDetailsColumns($pdo, 'student_details');
    $pdo->exec(
        'INSERT IGNORE INTO student_registrations (student_detail_id, student_name, email)
         SELECT student_details.id, student_details.student_name, student_details.email
         FROM student_details'
    );

    $adminEmail = getenv('REGISTRATION_ADMIN_EMAIL');
    $adminPasswordHash = getenv('REGISTRATION_ADMIN_PASSWORD_HASH');
    if (($adminEmail !== false && $adminEmail !== '') ||
        ($adminPasswordHash !== false && $adminPasswordHash !== '')) {
        if (!is_string($adminEmail) || !filter_var($adminEmail, FILTER_VALIDATE_EMAIL) ||
            !is_string($adminPasswordHash) ||
            (password_get_info($adminPasswordHash)['algo'] ?? 0) === 0) {
            throw new RuntimeException(
                'Set a valid REGISTRATION_ADMIN_EMAIL and a password hash in REGISTRATION_ADMIN_PASSWORD_HASH.'
            );
        }

        $adminStatement = $pdo->prepare('SELECT id, role FROM staff_users WHERE email = :email LIMIT 1');
        $adminStatement->execute(['email' => trim($adminEmail)]);
        $existingAdmin = $adminStatement->fetch();
        if ($existingAdmin) {
            if ($existingAdmin['role'] !== 'admin') {
                throw new RuntimeException('The configured administrator email already belongs to a teacher.');
            }
        } else {
            $adminStatement = $pdo->prepare(
                'INSERT INTO staff_users (full_name, email, password_hash, role)
                 VALUES (:full_name, :email, :password_hash, "admin")'
            );
            $adminStatement->execute([
                'full_name' => 'مدير المدرسة',
                'email' => trim($adminEmail),
                'password_hash' => $adminPasswordHash,
            ]);
        }
    }

    return $pdo;
}

function registrationUploadDirectory(): string
{
    $directory = getenv('REGISTRATION_UPLOAD_DIR');
    if ($directory !== false && $directory !== '') {
        return $directory;
    }

    $documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    if ($documentRoot === false) {
        $documentRoot = __DIR__;
    }

    return dirname($documentRoot) . DIRECTORY_SEPARATOR . 'private_registrations';
}