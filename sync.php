<?php
// Sincronização agendada. Exemplos:
//   cron:  0 7-19 * * 1-5  php /caminho/demandas/sync.php
//   web:   https://seu-site/demandas/sync.php?token=SEU_TOKEN
require __DIR__ . '/lib/bootstrap.php';
if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
    $t = (string) cfg('sync_token', '');
    if ($t === '' || !hash_equals($t, (string) ($_GET['token'] ?? ''))) {
        http_response_code(403);
        exit("Token inválido. Defina sync_token em config.local.php ou DEMANDAS_SYNC_TOKEN.\n");
    }
}

function sincronizar_painel(): void
{
    $lock = fopen(arquivo_sprint('sprint.lock'), 'c');
    if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('Falha ao reservar a sincronização.');
    try {
        $r = Importer::sincronizarLink();
        touch(arquivo_sprint('sprint-v3.ok'));
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    echo "OK: {$r['novas']} novas, {$r['atualizadas']} atualizadas, {$r['ocorrencias']} itens em {$r['semanas']} semanas.\n";
    if (PHP_SAPI === 'cli') {
        $q = db()->prepare("SELECT COALESCE(o.marcador, 'Sem marcador') AS etiqueta,COUNT(*) AS total
            FROM ocorrencias o JOIN demandas d ON o.demanda_id=d.id
            WHERE d.responsavel=? AND o.semana=? GROUP BY o.marcador ORDER BY etiqueta");
        $q->execute([eu(),segunda_de(hoje())]);
        $notas=db()->prepare("SELECT COUNT(*) FROM ocorrencias o JOIN demandas d ON d.id=o.demanda_id WHERE d.responsavel=? AND trim(o.briefing)<>''");
        $notas->execute([eu()]);
        echo 'Células com briefing = '.$notas->fetchColumn().PHP_EOL;
        foreach ($q as $linha) echo $linha['etiqueta'].' = '.$linha['total'].PHP_EOL;
    }
}

// O cron continua mesmo se uma das pautas falhar.
$principal = $GLOBALS['CFG'];
$perfis = ['principal'];
if (PHP_SAPI === 'cli' && is_file(__DIR__.'/config.debora.php')) $perfis[] = 'debora';
$falha = false;
foreach ($perfis as $perfil) {
    try {
        $GLOBALS['CFG'] = $perfil === 'debora' ? perfil_debora($principal) : $principal;
        if (PHP_SAPI === 'cli') echo eu() . PHP_EOL;
        sincronizar_painel();
    } catch (Throwable $e) {
        $falha = true;
        if (PHP_SAPI !== 'cli') http_response_code(500);
        echo 'ERRO: ' . $e->getMessage() . PHP_EOL;
    } finally {
        $GLOBALS['CFG'] = $principal;
    }
}
if ($falha) exit(1);
