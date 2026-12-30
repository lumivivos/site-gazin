<?php
declare(strict_types=1);

// Base usada por todas as páginas: configuração, banco, sessão e funções pequenas.

/** Maior valor de uma coluna integer do PostgreSQL. */
const MAX_INTEGER = 2147483647;

/** Lê config.local.json. As variáveis GAZIN_* (vindas do .env no Docker) têm prioridade. */
function config(): array
{
    static $config;
    if ($config === null) {
        $file = dirname(__DIR__) . '/config.local.json';
        $config = is_file($file)
            ? json_decode(ltrim((string) file_get_contents($file), "\xEF\xBB\xBF"), true, 16, JSON_THROW_ON_ERROR)
            : [];
        foreach ([
            'dsn' => 'GAZIN_DB_DSN',
            'user' => 'GAZIN_DB_USER',
            'password' => 'GAZIN_DB_PASSWORD',
            'schema' => 'GAZIN_DB_SCHEMA',
            'base_url' => 'GAZIN_BASE_URL',
            'timezone' => 'GAZIN_TIMEZONE',
        ] as $key => $variable) {
            $value = getenv($variable);
            if ($value !== false) {
                $config[$key] = $value;
            }
        }
    }
    return $config;
}

function databaseSchema(): string
{
    $schema = config()['schema'] ?? 'gazin_eventos';
    if (!preg_match('/\A[a-z_][a-z0-9_]{0,62}\z/', $schema)) {
        throw new RuntimeException('Nome de schema inválido.');
    }
    return $schema;
}

function db(): PDO
{
    static $db;
    if ($db === null) {
        $config = config();
        if (!str_starts_with($config['dsn'] ?? '', 'pgsql:')) {
            throw new RuntimeException('Configure uma conexão PDO do PostgreSQL.');
        }
        $db = new PDO($config['dsn'], $config['user'] ?? '', $config['password'] ?? '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $db->exec('SET client_encoding TO UTF8');
        $db->exec('SET search_path TO pg_catalog, "' . databaseSchema() . '"');
        query("SELECT set_config('TimeZone', ?, false)", [$config['timezone'] ?? 'America/Sao_Paulo'], $db);
    }
    return $db;
}

/** Executa SQL com os valores separados do texto (?), o que impede injeção de SQL. $connection só é usado dentro de db(). */
function query(string $sql, array $parameters = [], ?PDO $connection = null): PDOStatement
{
    $statement = ($connection ?? db())->prepare($sql);
    $statement->execute($parameters);
    return $statement;
}

/** Executa $work inteiro ou nada: se algo falhar no meio, o banco volta a como estava. */
function transaction(callable $work): mixed
{
    $connection = db();
    $connection->beginTransaction();
    try {
        $result = $work();
        $connection->commit();
        return $result;
    } catch (Throwable $error) {
        $connection->rollBack();
        throw $error;
    }
}

/** Escapa texto para HTML. Use em tudo o que for mostrado na tela. */
function e(string|int|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Lê um campo de $_GET ou $_POST como texto sem espaços nas pontas. Devolve '' se faltar ou não for texto. */
function input(array $source, string $key): string
{
    return is_string($source[$key] ?? null) ? trim($source[$key]) : '';
}

/** Lê um número inteiro de 1 até o limite do banco. Devolve null se faltar ou for inválido. */
function positiveInt(array $source, string $key): ?int
{
    return filter_var(input($source, $key), FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => MAX_INTEGER],
    ]) ?: null;
}

/** Confere o tamanho em letras, e não em bytes: "ã" conta como uma. */
function textLength(string $value, int $minimum, int $maximum): bool
{
    $length = iconv_strlen($value, 'UTF-8');
    return $length !== false && $length >= $minimum && $length <= $maximum;
}

/** Data por extenso: 18 de janeiro de 2027. */
function dateLabel(string $date): string
{
    $plainDate = new DateTimeImmutable(substr($date, 0, 10));
    $months = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
    return $plainDate->format('j') . ' de ' . $months[(int) $plainDate->format('n') - 1] . ' de ' . $plainDate->format('Y');
}

/** Data ou horário do banco no formato pedido. O padrão é o usado nas listas: 18/01 · 14:30. */
function formatDate(string $value, string $format = 'd/m · H:i'): string
{
    return (new DateTimeImmutable($value))->format($format);
}

/** Data de hoje (2027-01-18) no fuso configurado. O relógio do servidor pode estar em outro fuso. */
function today(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone(config()['timezone'] ?? 'America/Sao_Paulo')))->format('Y-m-d');
}

/** Diz se o site é aberto por HTTPS. Atrás de um proxy, quem informa é o base_url. */
function secureRequest(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || str_starts_with((string) (config()['base_url'] ?? ''), 'https://');
}

/** Link interno. Todas as páginas são ./ com parâmetros diferentes (veja public/index.php). */
function linkTo(array $parameters = []): string
{
    return './' . ($parameters ? '?' . http_build_query($parameters, '', '&', PHP_QUERY_RFC3986) : '');
}

/** Link completo usado no QR Code. Sem base_url, usa o endereço pelo qual a página foi aberta. */
function publicLink(array $parameters): string
{
    $base = rtrim((string) (config()['base_url'] ?? ''), '/');
    if ($base === '') {
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        if (!preg_match('/\A(?:[a-z0-9.-]+|\[[a-f0-9:]+\])(?::[0-9]+)?\z/i', $host)) {
            $host = 'localhost';
        }
        $path = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
        $base = (secureRequest() ? 'https://' : 'http://') . $host . rtrim($path, '/.');
    }
    return $base . substr(linkTo($parameters), 1);
}

/** Resposta das consultas automáticas do painel e do telão. */
function jsonResponse(array $data): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
}

function redirectTo(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}

function beginSession(): void
{
    session_name('gazin_eventos');
    session_start([
        'use_strict_mode' => true,
        'cookie_httponly' => true,
        'cookie_secure' => secureRequest(),
        'cookie_samesite' => 'Lax',
    ]);
}

/** Código secreto da sessão. Prova que o formulário enviado saiu deste site. */
function csrf(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function validCsrf(): bool
{
    return hash_equals(csrf(), input($_POST, 'csrf'));
}

/** Guarda um aviso para a próxima página. No painel ele vira um aviso temporário (showToast em admin.js). */
function notice(string $message, bool $error = false): void
{
    $_SESSION['notice'] = ['text' => $message, 'error' => $error];
}

/** Lê o aviso guardado e o apaga, para aparecer uma vez só. */
function takeNotice(): ?array
{
    $notice = $_SESSION['notice'] ?? null;
    unset($_SESSION['notice']);
    return $notice;
}

/** Estado do evento: open, closed ou drawn. Veja updateEvent(). */
function eventState(array $event): string
{
    if ($event['sorteado_em'] !== null) {
        return 'drawn';
    }
    return $event['encerrado_em'] === null ? 'open' : 'closed';
}

/** Busca o evento pelo código do link. $screen usa o código do telão, que é outro. */
function eventByCode(string $code, bool $screen = false): ?array
{
    if (!preg_match('/\A[a-f0-9]{32}\z/', $code)) {
        return null;
    }
    $column = $screen ? 'codigo_telao' : 'codigo';
    return query("SELECT * FROM gazin_eventos_eventos WHERE $column = ?", [$code])->fetch() ?: null;
}

/** Trava a linha do evento até o fim da transação. */
function lockEvent(int $id): array
{
    return query('SELECT * FROM gazin_eventos_eventos WHERE id = ? FOR UPDATE', [$id])->fetch()
        ?: throw new DomainException('Este evento não está mais disponível.');
}

function attendanceCount(int $id): int
{
    return (int) query('SELECT count(*) FROM gazin_eventos_presencas WHERE evento_id = ?', [$id])->fetchColumn();
}
