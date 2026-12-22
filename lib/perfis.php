<?php
declare(strict_types=1);

// Apenas os pontos de entrada do servidor podem escolher o perfil.
function perfil_debora(array $base): array
{
    $arquivo = dirname(__DIR__) . '/config.debora.php';
    $hash = is_file($arquivo) ? require $arquivo : '';
    if (!is_string($hash) || empty(password_get_info($hash)['algo'])) {
        throw new RuntimeException('Acesso da Débora não configurado.');
    }
    return array_replace($base, [
        'perfil' => 'debora', 'meu_nome' => 'Débora', 'senha' => $hash,
        'db' => dirname(__DIR__) . '/data/debora.sqlite', 'sync_token' => '',
    ]);
}

function arquivo_sprint(string $nome): string
{
    return dirname(cfg('db')) . '/' . (cfg('perfil') === 'debora' ? 'debora-' : '') . $nome;
}

function pasta_assets(): string
{
    return cfg('perfil') === 'debora' ? '../assets/' : 'assets/';
}

// Cada navegador tem um token próprio. Trocar a senha invalida os tokens.
function chave_dispositivo(string $token): string
{
    return hash_hmac('sha256', $token, (string)cfg('senha'));
}

function cookie_dispositivo(): string
{
    return 'demandas_lembrar_' . cfg('perfil');
}

function gravar_cookie_dispositivo(string $token, int $expira): bool
{
    return setcookie(cookie_dispositivo(), $token, [
        'expires' => $expira, 'path' => session_get_cookie_params()['path'],
        'secure' => true, 'httponly' => true, 'samesite' => 'Lax',
    ]);
}

function esquecer_dispositivo(): void
{
    $token = $_COOKIE[cookie_dispositivo()] ?? null;
    if (!is_string($token)) return;
    db()->prepare('DELETE FROM dispositivos WHERE chave=?')->execute([chave_dispositivo($token)]);
    gravar_cookie_dispositivo('', time()-3600);
    unset($_COOKIE[cookie_dispositivo()]);
}

function iniciar_acesso(bool $lembrar): void
{
    esquecer_dispositivo();
    session_regenerate_id(true);
    $_SESSION = [];
    if ($lembrar && session_get_cookie_params()['secure']) {
        $expira = time() + 30 * 86400;
        $token = bin2hex(random_bytes(32));
        db()->prepare('DELETE FROM dispositivos WHERE expira<=?')->execute([time()]);
        db()->prepare('INSERT INTO dispositivos(chave,expira) VALUES (?,?)')
            ->execute([chave_dispositivo($token), $expira]);
        if (gravar_cookie_dispositivo($token, $expira)) return;
    }
    $_SESSION['logado'] = cfg('perfil');
    $_SESSION['versao_login'] = hash('sha256', (string)cfg('senha'));
}

function autenticado(): bool
{
    $sessao = $_SESSION['logado'] ?? null;
    // Sessões anteriores à divisão dos painéis pertencem ao perfil principal.
    if ($sessao === true && cfg('perfil') === 'principal') return true;
    if ($sessao === cfg('perfil') && hash_equals(hash('sha256', (string)cfg('senha')), $_SESSION['versao_login'] ?? '')) return true;
    $token = $_COOKIE[cookie_dispositivo()] ?? '';
    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) return false;
    $consulta = db()->prepare('SELECT 1 FROM dispositivos WHERE chave=? AND expira>?');
    $consulta->execute([chave_dispositivo($token), time()]);
    if ($consulta->fetchColumn()) return true;
    esquecer_dispositivo();
    return false;
}
