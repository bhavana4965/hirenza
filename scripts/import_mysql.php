<?php
declare(strict_types=1);

// Command line only: this script empties tables before importing. Never runnable from the web.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/config.php';

$dumpPath = dirname(__DIR__) . '/talentAssessmentDB.sql';
$dump = file_get_contents($dumpPath);
if ($dump === false) {
    fwrite(STDERR, "Could not read talentAssessmentDB.sql\n");
    exit(1);
}

$pdo = db();
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

$patterns = [
    'users',
    'jd_uploads',
    'candidate_resumes',
    'assessment_generations',
    'job_match_results',
    'candidate_evaluation_reports',
    'assessment_invitations',
    'recruiter_notifications',
    'role_templates',
    'skill_matrices',
];

foreach ($patterns as $table) {
    $pdo->exec("TRUNCATE TABLE `$table`");
    if (!preg_match(
        '/COPY public\.' . preg_quote($table, '/') . '\s*\(([^)]*)\)\s+FROM stdin;\r?\n(.*?)^\\\\\.\r?\n/ms',
        $dump,
        $match
    )) {
        continue;
    }

    $columns = array_map('trim', explode(',', $match[1]));
    foreach (preg_split('/\r?\n/', trim($match[2])) as $line) {
        if ($line === '' || $line[0] === '\\') {
            continue;
        }
        $fields = explode("\t", $line);
        if (count($fields) !== count($columns)) {
            fwrite(STDERR, "Skipped malformed $table row with " . count($fields) . " fields\n");
            continue;
        }

        $values = [];
        foreach ($fields as $field) {
            if ($field === '\\N') {
                $values[] = null;
                continue;
            }
            if ($field === 't' || $field === 'f') {
                $values[] = $field === 't' ? 1 : 0;
                continue;
            }
            $field = str_replace(['\\\\', '\\t', '\\n', '\\r'], ['\\', "\t", "\n", "\r"], $field);
            $values[] = $field;
        }

        $columnSql = implode(', ', array_map(fn($column) => "`$column`", $columns));
        $placeholders = implode(', ', array_fill(0, count($values), '?'));
        $stmt = $pdo->prepare("INSERT INTO `$table` ($columnSql) VALUES ($placeholders)");
        foreach ($values as $index => $value) {
            $stmt->bindValue($index + 1, $value, $value === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        }
        $stmt->execute();
    }
    echo "Imported $table\n";
}

$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
echo "MySQL import complete.\n";
