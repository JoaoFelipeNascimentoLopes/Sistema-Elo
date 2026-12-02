<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/conexao.php';

/**
 * Divide um script SQL em instruções individuais, ignorando comentários
 * (-- ..., # ..., /* ... *\/) e preservando ponto e vírgula dentro de strings.
 *
 * @return list<string>
 */
function eloSplitSqlStatements(string $sql): array
{
    $sql = preg_replace('/^\xEF\xBB\xBF/', '', $sql) ?? $sql;
    $statements = [];
    $buffer = '';
    $len = strlen($sql);
    $inSingle = false;
    $inDouble = false;
    $inLineComment = false;
    $inBlockComment = false;

    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];
        $next = ($i + 1 < $len) ? $sql[$i + 1] : '';

        if ($inLineComment) {
            if ($ch === "\n") {
                $inLineComment = false;
                $buffer .= "\n";
            }
            continue;
        }
        if ($inBlockComment) {
            if ($ch === '*' && $next === '/') {
                $inBlockComment = false;
                $i++;
            }
            continue;
        }
        if ($inSingle) {
            $buffer .= $ch;
            if ($ch === '\\' && $next !== '') {
                $buffer .= $next;
                $i++;
            } elseif ($ch === "'") {
                if ($next === "'") {
                    $buffer .= $next;
                    $i++;
                } else {
                    $inSingle = false;
                }
            }
            continue;
        }
        if ($inDouble) {
            $buffer .= $ch;
            if ($ch === '\\' && $next !== '') {
                $buffer .= $next;
                $i++;
            } elseif ($ch === '"') {
                $inDouble = false;
            }
            continue;
        }

        if ($ch === '-' && $next === '-') {
            $after = ($i + 2 < $len) ? $sql[$i + 2] : '';
            if ($after === ' ' || $after === "\t" || $after === "\r" || $after === "\n" || $after === '') {
                $inLineComment = true;
                $i++;
                continue;
            }
        }
        if ($ch === '#') {
            $inLineComment = true;
            continue;
        }
        if ($ch === '/' && $next === '*') {
            $inBlockComment = true;
            $i++;
            continue;
        }
        if ($ch === "'") {
            $inSingle = true;
            $buffer .= $ch;
            continue;
        }
        if ($ch === '"') {
            $inDouble = true;
            $buffer .= $ch;
            continue;
        }
        if ($ch === ';') {
            $trimmed = trim($buffer);
            if ($trimmed !== '') {
                $statements[] = $trimmed;
            }
            $buffer = '';
            continue;
        }

        $buffer .= $ch;
    }

    $trimmed = trim($buffer);
    if ($trimmed !== '') {
        $statements[] = $trimmed;
    }

    return $statements;
}

function eloEnsureMigrationTable(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS tbSchemaMigration (
            arquivo VARCHAR(255) NOT NULL,
            aplicadaEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (arquivo)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

/** @return list<string> */
function eloListMigrationFiles(): array
{
    $dir = __DIR__ . DIRECTORY_SEPARATOR . 'migrations';
    if (!is_dir($dir)) {
        return [];
    }
    $files = glob($dir . DIRECTORY_SEPARATOR . '*.sql') ?: [];
    $names = array_map('basename', $files);
    sort($names, SORT_STRING);
    return $names;
}

/** @return array<string, string> */
function eloAppliedMigrations(PDO $pdo): array
{
    $rows = $pdo->query('SELECT arquivo, aplicadaEm FROM tbSchemaMigration ORDER BY arquivo ASC')->fetchAll(PDO::FETCH_ASSOC);
    $map = [];
    foreach ($rows as $r) {
        $map[(string) $r['arquivo']] = (string) $r['aplicadaEm'];
    }
    return $map;
}

eloEnsureMigrationTable($pdo);

$args = array_slice($argv, 1);
$modeStatus = false;
$modeBaseline = false;
$baselineCutoff = null;

foreach ($args as $arg) {
    if ($arg === '--status') {
        $modeStatus = true;
    } elseif ($arg === '--baseline') {
        $modeBaseline = true;
    } elseif (str_starts_with($arg, '--baseline=')) {
        $modeBaseline = true;
        $val = trim(substr($arg, strlen('--baseline=')));
        if (!preg_match('/^\d{8}$/', $val)) {
            fwrite(STDERR, "Formato inválido para --baseline. Use --baseline=AAAAMMDD (ex.: --baseline=20261128).\n");
            exit(1);
        }
        $baselineCutoff = $val;
    } elseif ($arg === '--help' || $arg === '-h') {
        fwrite(STDOUT, "Uso:\n");
        fwrite(STDOUT, "  php db/migrate.php                      Aplica todas as migrations pendentes\n");
        fwrite(STDOUT, "  php db/migrate.php --status             Lista migrations aplicadas e pendentes\n");
        fwrite(STDOUT, "  php db/migrate.php --baseline           Marca todas as migrations atuais como aplicadas (sem executar)\n");
        fwrite(STDOUT, "  php db/migrate.php --baseline=AAAAMMDD  Marca como aplicadas apenas migrations com data <= AAAAMMDD\n");
        exit(0);
    } else {
        fwrite(STDERR, "Opção desconhecida: $arg (use --help)\n");
        exit(1);
    }
}

$allFiles = eloListMigrationFiles();
$applied = eloAppliedMigrations($pdo);

if ($modeStatus) {
    if (!$allFiles) {
        fwrite(STDOUT, "Nenhuma migration encontrada em db/migrations/.\n");
        exit(0);
    }
    $pendingCount = 0;
    foreach ($allFiles as $file) {
        if (isset($applied[$file])) {
            fwrite(STDOUT, "[APLICADA {$applied[$file]}] $file\n");
        } else {
            $pendingCount++;
            fwrite(STDOUT, "[PENDENTE]                   $file\n");
        }
    }
    fwrite(STDOUT, "\nTotal: " . count($allFiles) . " migration(s) · Pendentes: $pendingCount\n");
    exit(0);
}

if ($modeBaseline) {
    $insert = $pdo->prepare('INSERT IGNORE INTO tbSchemaMigration (arquivo) VALUES (:arquivo)');
    $marked = 0;
    foreach ($allFiles as $file) {
        if (isset($applied[$file])) {
            continue;
        }
        if ($baselineCutoff !== null) {
            if (!preg_match('/^(\d{8})/', $file, $m) || $m[1] > $baselineCutoff) {
                continue;
            }
        }
        $insert->execute(['arquivo' => $file]);
        $marked++;
        fwrite(STDOUT, "[BASELINE] Marcada como aplicada: $file\n");
    }
    fwrite(STDOUT, "Baseline concluído. $marked migration(s) registrada(s) em tbSchemaMigration.\n");
    exit(0);
}

$pending = array_values(array_filter($allFiles, static fn (string $f): bool => !isset($applied[$f])));
if (!$pending) {
    fwrite(STDOUT, "Banco já está atualizado. Nenhuma migration pendente.\n");
    exit(0);
}

$insert = $pdo->prepare('INSERT INTO tbSchemaMigration (arquivo) VALUES (:arquivo)');
$appliedNow = 0;

foreach ($pending as $file) {
    $fullPath = __DIR__ . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . $file;
    $sql = file_get_contents($fullPath);
    if ($sql === false) {
        fwrite(STDERR, "Erro: não foi possível ler $fullPath\n");
        exit(1);
    }
    $statements = eloSplitSqlStatements($sql);
    fwrite(STDOUT, "Aplicando $file (" . count($statements) . " instrução(ões))... ");

    try {
        foreach ($statements as $stmt) {
            $pdo->exec($stmt);
        }
        $insert->execute(['arquivo' => $file]);
        $appliedNow++;
        fwrite(STDOUT, "OK\n");
    } catch (Throwable $e) {
        fwrite(STDERR, "FALHOU!\nErro em $file: " . $e->getMessage() . "\n");
        exit(1);
    }
}

fwrite(STDOUT, "\nConcluído com sucesso! $appliedNow migration(s) aplicada(s).\n");
