<?php
declare(strict_types=1);

// Instalação, pelo terminal. Os dois comandos podem ser repetidos sem apagar nada:
//   php bin/setup.php schema            cria ou atualiza as tabelas (database/001_gazin_eventos.sql)
//   php bin/setup.php admin <usuario>   cria o acesso ao painel ou troca a senha, lida de GAZIN_ADMIN_PASSWORD

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/src/bootstrap.php';

try {
    $command = $argv[1] ?? '';
    if ($command === 'schema') {
        $sql = file_get_contents(dirname(__DIR__) . '/database/001_gazin_eventos.sql');
        if ($sql === false) {
            throw new RuntimeException('O arquivo de instalação do banco está indisponível.');
        }
        // Troca o nome padrão pelo schema configurado. As aspas evitam alterar os nomes das tabelas.
        $schema = databaseSchema();
        $sql = str_replace(["'gazin_eventos'", '"gazin_eventos"'], ["'$schema'", '"' . $schema . '"'], $sql);
        db()->exec($sql);
        echo 'Instalação concluída no schema ' . $schema . '.' . PHP_EOL;
        exit;
    }

    if ($command === 'admin' && preg_match('/\A[A-Za-z0-9._-]{1,80}\z/', $argv[2] ?? '')) {
        $user = $argv[2];
        $password = getenv('GAZIN_ADMIN_PASSWORD');
        if ($password === false) {
            if (stream_isatty(STDIN)) {
                fwrite(STDERR, 'Forneça a senha via entrada padrão redirecionada ou variável GAZIN_ADMIN_PASSWORD.' . PHP_EOL);
                exit(1);
            }
            $password = rtrim((string) fgets(STDIN), "\r\n");
        }
        if (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
            fwrite(STDERR, 'A senha do painel deve ter entre 12 e 72 bytes.' . PHP_EOL);
            exit(1);
        }
        query(
            'INSERT INTO gazin_eventos_administradores (usuario, senha_hash) VALUES (?, ?)
             ON CONFLICT (usuario) DO UPDATE SET senha_hash = EXCLUDED.senha_hash',
            [$user, password_hash($password, PASSWORD_DEFAULT)]
        );
        echo 'Acesso ao painel configurado para ' . $user . '.' . PHP_EOL;
        exit;
    }

    fwrite(STDERR, 'Uso: php bin/setup.php schema | php bin/setup.php admin <usuario>' . PHP_EOL);
    exit(1);
} catch (PDOException $error) {
    $message = match ($error->getCode()) {
        '42501' => 'A conta conectada não tem permissão para executar a operação no PostgreSQL.',
        '42P01' => 'O schema da aplicação ainda não foi instalado.',
        default => 'Confira a conexão e as permissões do PostgreSQL.',
    };
    fwrite(STDERR, $message . ' Código ' . $error->getCode() . '.' . PHP_EOL);
    exit(1);
} catch (Throwable $error) {
    fwrite(STDERR, 'Confira config.local.json e a extensão pdo_pgsql do PHP.' . PHP_EOL);
    exit(1);
}
