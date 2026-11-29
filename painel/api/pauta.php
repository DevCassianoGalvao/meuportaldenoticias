<?php
declare(strict_types=1);

/**
 * Ações da Mesa chamadas pelo JavaScript (POST com X-CSRF; login conferido em _inicio.php).
 * Fluxo: docs/03-fluxo-editorial.md. Cada ação responde JSON {ok, ...} ou {ok:false, erro}.
 */

require __DIR__ . '/_inicio.php';

use Ia\ErroIa;

function pauta_ou_erro(int $id): array
{
    $p = $id ? Db::one('SELECT * FROM pautas WHERE id = ?', [$id]) : null;
    if (!$p) {
        responder_erro('Essa pauta não existe mais.', 404);
    }
    return $p;
}

$acao = post('acao');
$pautaId = post_int('pauta_id', 0, PHP_INT_MAX, 0);
$versaoId = post_int('versao_id', 0, PHP_INT_MAX, 0);
tempo_limite(240);

try {
    switch ($acao) {
        case 'gerar':
            $pauta = pauta_ou_erro($pautaId);
            if ($pauta['status'] === 'gerando' && strtotime((string) $pauta['atualizado_em']) > time() - 300) {
                responder_erro('As versões desta pauta já estão sendo geradas. Espere um pouco e recarregue a página.', 409);
            }
            $portais = array_map('intval', (array) ($_POST['portais'] ?? []));
            $tom = post('tom');
            $editoria = post_int('editoria_id', 0, 65535, 0);
            $campos = ['tom' => isset(Portais::TONS[$tom]) ? $tom : null, 'atualizado_em' => agora()];
            if ($pauta['origem'] !== 'ditada') {
                $campos['instrucoes'] = mb_substr(post('instrucoes'), 0, 2000) ?: null;
            }
            Db::update('pautas', $campos, 'id = ?', [$pautaId]);
            $n = Versoes::gerar($pautaId, $portais, post_bool('refazer_ficha') === 1);
            if ($editoria && Db::val('SELECT 1 FROM editorias WHERE id = ?', [$editoria]) && post_bool('editoria_manual')) {
                Db::update('pautas', ['editoria_id' => $editoria], 'id = ?', [$pautaId]);
            }
            responder_json(['ok' => true, 'mensagem' => $n === 1 ? '1 versão gerada' : "$n versões geradas"]);

        case 'salvar_versao':
            $campos = [];
            foreach (['titulo_card', 'legenda', 'primeiro_comentario', 'titulo_site', 'corpo_site', 'foto_foco', 'foto_credito'] as $c) {
                if (isset($_POST[$c])) {
                    $campos[$c] = (string) $_POST[$c];
                }
            }
            $v = Versoes::salvarEdicao($versaoId, $campos);
            $irmas = array_map([Versoes::class, 'paraTela'], Versoes::daPauta((int) $v['pauta_id']));
            responder_json(['ok' => true, 'versao' => Versoes::paraTela($v), 'versoes' => $irmas]);

        case 'conferir':
            Versoes::conferirAviso($versaoId, post('codigo'));
            responder_json(['ok' => true, 'versao' => Versoes::paraTela(Versoes::obter($versaoId))]);

        case 'refazer':
            Versoes::refazer($versaoId, post('tom') ?: null);
            responder_json(['ok' => true, 'mensagem' => 'Versão reescrita', 'versao' => Versoes::paraTela(Versoes::obter($versaoId))]);

        case 'usar_foto':
            Versoes::usarFoto($versaoId, post('local'));
            responder_json(['ok' => true, 'versao' => Versoes::paraTela(Versoes::obter($versaoId))]);

        case 'usar_foto_em_todas':
            pauta_ou_erro($pautaId);
            $r = Versoes::usarFotoEmTodas($pautaId, post('local'));
            $msg = $r['trocadas'] === 1 ? 'Foto colocada na versão.' : 'Foto colocada em ' . $r['trocadas'] . ' versões.';
            if ($r['agendadas']) {
                $msg .= ' As versões agendadas não mudaram: troque a foto de cada uma na gaveta.';
            }
            responder_json(['ok' => true, 'mensagem' => $msg]);

        case 'remover_foto':
            pauta_ou_erro($pautaId);
            $n = Versoes::removerFotoDaPauta($pautaId, post('local'));
            responder_json(['ok' => true, 'mensagem' => 'Foto removida.' . ($n ? ' As versões que usavam essa foto trocaram para outra.' : '')]);

        case 'enviar_foto':
            $pauta = pauta_ou_erro($pautaId);
            if (empty($_FILES['arquivo'])) {
                responder_erro('Escolha uma foto.');
            }
            $item = Versoes::acrescentarFotoNaPauta($pautaId, Fotos::doEnvio($pautaId, $_FILES['arquivo']));
            $saida = ['ok' => true, 'foto' => ['local' => $item['local'], 'url' => url_upload($item['local']), 'origem' => 'upload']];
            if (!$versaoId) {
                // versões ainda sem foto recebem a nova automaticamente
                $semFoto = array_map('intval', array_column(Db::all("SELECT portal_id FROM versoes WHERE pauta_id = ? AND foto_local IS NULL AND status IN ('rascunho','aprovada')", [$pautaId]), 'portal_id'));
                Versoes::distribuirFotos($pautaId, $semFoto);
            }
            if ($versaoId) {
                Versoes::usarFoto($versaoId, $item['local']);
                $saida['versao'] = Versoes::paraTela(Versoes::obter($versaoId));
            }
            responder_json($saida);

        case 'buscar_fotos':
            pauta_ou_erro($pautaId);
            $termos = trim(post('termos'));
            if (mb_strlen($termos) < 2) {
                responder_erro('Escreva o que buscar.');
            }
            $prov = Fotos\Busca::provedor();
            $resultados = array_slice($prov->buscar(mb_substr($termos, 0, 200), $pautaId), 0, 24);
            responder_json(['ok' => true, 'resultados' => $resultados, 'consultas' => $prov instanceof Fotos\Pixabay ? $prov->consultasUsadas : []]);

        case 'escolher_foto':
            pauta_ou_erro($pautaId);
            $imagem = post('imagem');
            if (!str_starts_with($imagem, 'simulado:') && !preg_match('~^https?://~i', $imagem)) {
                responder_erro('Endereço de foto inválido.');
            }
            $item = Versoes::acrescentarFotoNaPauta($pautaId, Fotos::daBusca($pautaId, $imagem, post('pagina'), mb_substr(post('origem'), 0, 120)));
            $saida = ['ok' => true, 'foto' => ['local' => $item['local'], 'url' => url_upload($item['local']), 'origem' => 'busca']];
            if (!$versaoId) {
                // versões ainda sem foto recebem a nova automaticamente
                $semFoto = array_map('intval', array_column(Db::all("SELECT portal_id FROM versoes WHERE pauta_id = ? AND foto_local IS NULL AND status IN ('rascunho','aprovada')", [$pautaId]), 'portal_id'));
                Versoes::distribuirFotos($pautaId, $semFoto);
            }
            if ($versaoId) {
                Versoes::usarFoto($versaoId, $item['local']);
                $saida['versao'] = Versoes::paraTela(Versoes::obter($versaoId));
            }
            responder_json($saida);

        case 'tarja_urgente':
            pauta_ou_erro($pautaId);
            Db::update('pautas', ['urgente' => post_bool('urgente'), 'atualizado_em' => agora()], 'id = ?', [$pautaId]);
            responder_json(['ok' => true]);

        case 'descartar':
            pauta_ou_erro($pautaId);
            Pautas::descartar($pautaId);
            responder_json(['ok' => true, 'mensagem' => 'Pauta descartada']);

        case 'desfazer_descarte':
            pauta_ou_erro($pautaId);
            Pautas::desfazerDescarte($pautaId);
            responder_json(['ok' => true]);

        case 'aprovar':
            // marca as versões como aprovadas; o navegador gera e envia os cards em seguida
            $pauta = pauta_ou_erro($pautaId);
            $ids = array_map('intval', (array) ($_POST['versoes'] ?? []));
            $versoes = array_values(array_filter(Versoes::daPauta($pautaId), fn($v) => in_array((int) $v['id'], $ids, true)));
            if (!$versoes) {
                responder_erro('Escolha pelo menos uma versão para aprovar.');
            }
            foreach (Versoes::bloqueios($versoes) as $vid => $motivos) {
                if ($motivos) {
                    $nome = Db::val('SELECT p.nome FROM versoes v JOIN portais p ON p.id = v.portal_id WHERE v.id = ?', [$vid]);
                    responder_erro($nome . ': ' . implode(', ', $motivos) . '.');
                }
            }
            $saida = [];
            foreach ($versoes as $v) {
                if ($v['status'] === 'rascunho') {
                    Db::update('versoes', ['status' => 'aprovada', 'aprovada_em' => agora(), 'atualizado_em' => agora()], 'id = ?', [(int) $v['id']]);
                } elseif (!in_array($v['status'], ['aprovada', 'agendada'], true)) {
                    continue;
                }
                $saida[] = (int) $v['id'];
            }
            responder_json(['ok' => true, 'versoes' => $saida]);

        case 'agendar':
            pauta_ou_erro($pautaId);
            $ids = array_map('intval', (array) ($_POST['versoes'] ?? []));
            $plano = Agenda::agendar($ids, post_bool('urgente') === 1);
            $primeiro = $plano[0]['horario'];
            $ultimo = end($plano)['horario'];
            $fmt = fn($h) => date('H\hi', strtotime($h));
            $n = count($plano);
            $msg = post_bool('urgente')
                ? 'Saindo agora: ' . $n . ($n === 1 ? ' portal' : ' portais') . ' nos próximos ' . max(1, (int) ceil((strtotime($ultimo) - time()) / 60)) . ' minutos'
                : 'Agendado: ' . $n . ($n === 1 ? ' portal, às ' . $fmt($primeiro) : ' portais, das ' . $fmt($primeiro) . ' às ' . $fmt($ultimo));
            if (date('Y-m-d', strtotime($ultimo)) !== date('Y-m-d')) {
                $msg .= ' (alguns ficam para outro dia, por causa da janela ou do limite diário)';
            }
            responder_json(['ok' => true, 'mensagem' => $msg, 'plano' => $plano]);

        case 'mudar_horario':
            $novo = Agenda::mudarHorario($versaoId, post('horario'));
            responder_json(['ok' => true, 'horario' => $novo]);

        case 'tentar_de_novo':
            $n = Meta\Publicador::tentarDeNovo($versaoId);
            if (!$n) {
                responder_erro('Não há publicação com erro nesta versão.');
            }
            responder_json(['ok' => true, 'mensagem' => 'De volta à fila. Sai no próximo minuto.']);

        case 'cancelar':
            Agenda::cancelar($versaoId);
            responder_json(['ok' => true, 'mensagem' => 'Publicação cancelada. A versão voltou para a Mesa.']);
    }
    responder_erro('Ação desconhecida.', 400);
} catch (ErroIa $e) {
    responder_erro($e->getMessage(), 422);
} catch (RuntimeException $e) {
    responder_erro($e->getMessage(), 422);
} catch (Throwable $e) {
    registrar_log('erro', 'api:pauta', $acao . ': ' . $e->getMessage() . ' em ' . basename($e->getFile()) . ':' . $e->getLine());
    responder_erro('Algo deu errado. O erro ficou nos registros, em Ajustes › Registro.', 500);
}
