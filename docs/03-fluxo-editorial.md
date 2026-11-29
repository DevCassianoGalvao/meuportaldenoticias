# 03 — Fluxo editorial

## 1. Como uma pauta nasce

| Origem | Como entra | O que o sistema faz |
|---|---|---|
| **Fonte** | `cron/coletar.php` encontra um item novo numa fonte | Baixa a página, extrai título, texto e fotos (`07-fontes-e-coleta.md`) e cria a pauta como `nova` |
| **Link** | Na Mesa, "Nova pauta › Colar link" | Faz a mesma extração na hora e abre a pauta |
| **Ditada** | Na Mesa, "Nova pauta › Escrever" | O dono escreve o texto ou a ideia, escolhe o modo e, se quiser, envia fotos ou termos de busca |

**Pauta ditada, modos:**
- **Fiel:** a IA reorganiza e reescreve o que o dono escreveu em cada portal, sem acrescentar fatos.
- **Desenvolver:** o dono dá só a ideia ("Feira de flores no sábado na Praça do Suspiro, das 9h às 17h, entrada grata") e a IA escreve a matéria completa. Mesmo nesse modo, fatos específicos (nomes, números, datas, falas) só podem vir do que o dono escreveu. Quando faltar algo essencial, a IA deixa um marcador `[confirmar: …]`, que a Mesa destaca e que **bloqueia a aprovação** até ser resolvido.

Se o texto de "Escrever pauta" for só um endereço de site, a Mesa lê a matéria como no "Colar link"; se sobrar menos de 20 caracteres além dos endereços, recusa e orienta a usar o "Colar link".

O dono é o autor da pauta ditada: o sistema não confere o que ele afirma. As regras contra invenção valem para o que a IA acrescentar.

## 2. Pré-seleção dos portais (regras + ajuste)

Quando a pauta é criada, `portais_marcados` recebe os portais que atendem **todas** estas condições:
1. O portal está ativo.
2. A fonte da pauta está ligada ao portal em `portal_fonte`. Pautas de link ou ditadas não têm fonte; nesse caso, nada vem marcado e o dono escolhe.
3. Se a ligação tem `palavras_exigidas`, o título ou o texto contém pelo menos uma delas (sem diferenciar maiúsculas nem acentos).
4. A editoria da pauta está em `editorias_aceitas` do portal, ou o portal aceita todas.

Na Mesa, o dono marca e desmarca livremente antes de gerar as versões. Também pode acrescentar ou tirar portais depois de gerar: acrescentar gera só a versão nova; tirar marca a versão como `descartada`.

## 3. Gerar as versões

Botão **"Gerar versões"** (status `nova` → `gerando`):
1. **Extração de fatos:** uma chamada à IA transforma o texto da fonte numa ficha de fatos. A ficha é guardada e reaproveitada se o dono pedir para refazer.
2. **Redação:** **uma chamada só** gera as versões de todos os portais marcados. Assim a IA enxerga as versões lado a lado e consegue fazê-las realmente diferentes. Com mais de 8 portais, divide-se em lotes de até 8, e cada lote recebe os títulos dos lotes anteriores como "não repetir".
3. **Verificação** de números e nomes contra a fonte (`04-ia-jornalista.md`). Os avisos ficam em `versoes.alertas`.
4. **Fotos:** distribuição das fotos entre as versões (seção 5).
5. A pauta vai para `em_revisao` e a Mesa mostra a folha de contato.

A geração não acontece sozinha quando uma pauta chega. Ela só roda quando o dono abre a pauta e pede, para não gastar IA com o que vai ser descartado.

## 4. A Mesa de aprovação

Para cada versão, a folha de contato mostra o card de feed renderizado ao vivo (HTML/CSS do template do portal) com o nome do portal embaixo. Ao clicar num card abre-se o editor da versão:
- título do card (contador de caracteres, limite de 90);
- legenda completa;
- primeiro comentário;
- foto: trocar entre as fotos da pauta, buscar na internet, enviar do computador e ajustar o enquadramento arrastando o foco;
- tom: trocar e pedir "Reescrever esta versão" (nova chamada à IA só para ela);
- alertas do verificador, que precisam ser marcados como conferidos;
- prévia do Story;
- para portal com site: título e texto do site.

**Ações:**
- **Aprovar e agendar:** aprova as versões selecionadas (todas por padrão). Ver seção 6.
- **Postar agora:** o mesmo, com horários imediatos (seção 7). Não muda o card.
- **Reescrever todas:** gera as versões de novo, guardando as edições manuais só se o dono pedir.
- **Descartar pauta:** vai para `descartada`.

**A aprovação fica bloqueada** enquanto houver:
- um marcador `[confirmar: …]` no texto;
- um alerta do verificador não conferido;
- uma versão sem foto;
- uma versão de portal sem conexão com a Meta.

O botão mostra o motivo, por exemplo: "Falta conferir 2 alertas".

> Implementação: o título que não cabe no card é conferido no navegador (só ele sabe medir a fonte). A trava de "portal sem conexão" fica desligada quando `simular.meta` está ligado, para dar para testar a Mesa antes da fase 5. "Reescrever todas" troca os textos das versões não agendadas e mantém as fotos já escolhidas; as versões agendadas não mudam. Uma foto acrescentada à pauta vai sozinha para as versões que estão sem foto.

## 5. Fotos por versão

Ordem de preferência para cada versão:
1. As fotos da própria fonte, distribuídas em rodízio: com 3 fotos e 10 portais, cada foto vai para 3 ou 4 portais.
2. Se houver só uma foto, todos usam a mesma, com enquadramentos (`foto_foco`) levemente diferentes, sem cortar rostos. A IA não tem como saber onde estão os rostos, então o padrão é o centro e o dono ajusta.
3. **Sem nenhuma foto da matéria** (a página não tinha, ou o site bloqueou o download) e com o **Pixabay** ligado em Ajustes › IA, "Gerar versões" busca sozinho até 3 fotos ilustrativas com as buscas em inglês da ficha (`termos_banco_imagem`), uma foto por busca, e, por último, a editoria em inglês (menos nas editorias sensíveis). As fotos do Pixabay têm licença livre; o crédito fica "Autor/Pixabay (imagem ilustrativa)". Se a busca falhar, a pauta segue sem foto e o motivo vai para o Registro.
4. Se a pauta não tiver foto, ou se a IA sugerir `termos_busca_imagem` (show, banda, local conhecido), a Mesa mostra o botão "Buscar fotos" com esses termos já preenchidos. Os resultados aparecem como opções, com a origem visível, e **só são baixados quando o dono escolhe um**.
5. O dono também pode enviar uma foto do computador.

**Fotos da pauta:** cada foto da faixa "Fotos" tem **Usar em todas** (põe a foto em todas as versões não agendadas) e **Remover** (pede um segundo clique). Ao remover, as versões não agendadas que usavam a foto passam para a primeira que sobrar, ou ficam sem foto; se uma versão agendada ou publicada usa a foto, a remoção é recusada. O arquivo só é apagado quando nenhuma versão aponta para ele.

**Crédito:** cada foto da pauta guarda um `credito`, que vai para `versoes.foto_credito` quando a foto entra na versão. O dono edita na gaveta ("Crédito da foto"). O crédito aparece como "Foto: …" no site e numa linha no fim da legenda das redes.

O sistema nunca gera imagem com IA.

O botão "Buscar fotos" só aparece quando a busca está ligada em Ajustes › IA (Pixabay ou Brave Search); sem ela, a Mesa usa as fotos da fonte e as enviadas do computador. Só o Pixabay é usado sem o dono escolher, porque as fotos da busca na web têm dono.

## 6. Agendamento escalonado

Quando o dono clica em "Aprovar e agendar", acontece isto:
1. O navegador converte o card de feed e o de Story de cada versão aprovada em JPEG e envia para `painel/api/enviar-card.php` (`05-cards-e-templates.md`).
2. Depois que todos os cards chegam, o servidor chama `Agenda::agendar($versoes, $urgente)` e cria as linhas em `publicacoes`.
3. A tela mostra a **prévia do agendamento** (portal → horário). O dono pode ajustar o horário de qualquer portal antes de confirmar.

**Algoritmo (`Agenda`)** para pauta não urgente:

```
ordem  = portais da pauta em ordem aleatória
inicio = agora + 5 min
acumulado = 0
para cada portal p em ordem:
    acumulado += aleatório(5, 20) minutos          # escalonamento entre portais (o 1º também recebe)
    t = inicio + acumulado
    t = max(t, ultimo_feed_agendado(p) + p.intervalo_min)
    se t fora da janela [p.hora_inicio, p.hora_fim]:
        t = próximo dia, p.hora_inicio + aleatório(0, 15) min
    enquanto posts_feed_no_dia(p, t) >= p.posts_dia_max:
        t = próximo dia, p.hora_inicio + aleatório(0, 15) min
    t += aleatório(0, 59) segundos
    ig_feed  = t                  (se p.postar_ig_feed)
    ig_story = t + 2 min          (se p.postar_ig_story)
    fb       = t + aleatório(1, 4) min   (se p.postar_fb)
```

**Limite do Instagram:** cada pauta consome 2 publicações por conta (feed e Story). O formulário do portal avisa se `posts_dia_max × 2` passar de 40, para manter folga em relação ao limite da Meta de 50 publicações pela API em 24 horas.

## 7. Postar agora

Só muda os horários. A tarja "Urgente" do card é outra escolha: a caixa **Tarja "Urgente" no card** no topo da pauta (`pautas.urgente`), que também vem marcada quando o dono marca "Urgente" ao escrever a pauta. Ligar ou desligar a tarja redesenha os cards e refaz os que já estão agendados, sem mudar o horário.

O "Postar agora" usa o mesmo fluxo, com estas diferenças:
- `inicio = agora + 2 min`;
- intervalo entre portais aleatório de 1 a 3 minutos;
- ignora a janela de horário, o `intervalo_min` e o `posts_dia_max` (mas avisa se passar do limite diário);
- o cron de publicação processa primeiro as pautas com tarja "Urgente" e, entre as outras, as de horário mais cedo.

## 8. Depois de agendado

- **Antes de publicar** (estado `fila`): dá para editar a versão (o card é gerado e enviado de novo), mudar o horário ou cancelar.
- **Depois de publicado:** a versão vira somente leitura, com link para cada post. Editar ou apagar o post se faz direto no Instagram ou no Facebook.
- Se uma publicação falhar de forma definitiva, a versão fica `parcial` ou `erro`. A Mesa mostra o motivo e o botão "Tentar de novo".

## 9. Site (quando o portal tem)

Ao publicar o feed do Instagram, a versão também é publicada no site (`site_publicada_em = agora()`), com título e corpo do site. A legenda dessa versão termina com `Leia mais: https://DOMINIO/editoria/slug`. No Facebook o link fica clicável; no Instagram, não, mas fica visível.
