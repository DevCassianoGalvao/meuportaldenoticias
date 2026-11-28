# 09 — Monitoramento e alertas

## Tela "Monitorar"

O período é escolhido no topo: Hoje, 7 dias (padrão) ou 30 dias. Logo abaixo vem uma frase-resumo, em texto: "Nos últimos 7 dias: 312 posts em 10 portais, alcance de 184 mil pessoas, 3 erros."

### 1. Placar por portal (o centro da tela)
Uma tabela ordenável, com uma linha por portal:

| Portal | Posts | Alcance | Alcance por post | Curtidas | Comentários | Compart. | Seguidores (variação) | Erros | Alcance diário |
|---|---|---|---|---|---|---|---|---|---|
| logo + nome | n | soma | média | soma | soma | soma | atual (+Δ) | n | minigráfico |

- Clicar na linha abre o detalhe do portal: os mesmos números por rede (feed, Stories, Facebook), a lista de posts do período e o desempenho médio por editoria.
- Valores abaixo de 50% da média da rede ficam destacados, para mostrar onde agir.

### 2. Alcance da rede por dia
Gráfico de linha com o total da rede, com seletor para isolar portais.

### 3. Melhores posts do período
Os 10 posts com mais alcance: miniatura do card, portal, título, métricas e link para o post.

### 4. Editorias
Alcance médio por post em cada editoria, num gráfico de barras ordenado. Ajuda a decidir o que priorizar.

### 5. Saúde do sistema
- **Conexões Meta:** estado de cada portal (ok / erro, com o motivo).
- **Fontes com problema:** erros seguidos e o último erro.
- **Fila:** posts agendados nas próximas 24 horas, por portal.
- **Limite do Instagram:** uso das últimas 24 horas por conta (ex.: 18 de 50).
- **Cron:** horário da última execução de cada script, guardado em `configuracoes` (`cron_ultimo_{nome}`). Se `publicar` passar de 10 minutos sem rodar, ou `coletar` passar de 20 minutos, aparece o aviso "O agendador parou".
- **IA no mês:** custo estimado em US$ e em tokens, por provedor e por tarefa, contra o teto configurado.

Implementação: `app/Monitor.php` (consultas), `painel/paginas/monitorar.php`, `_graficos.php` (linha e minigráficos em SVG; barras em HTML para o texto não encolher) e `assets/js/monitorar.js` (ordenar o placar, trocar a série e mostrar o valor do dia ao passar o mouse). Cada gráfico mostra uma série só, na cor lápis, e a linha diária tem a tabela com os números logo abaixo.

**Envio:** os alertas são gravados na hora e enviados pelo `cron/publicar.php` (a cada minuto) e pelo `cron/metricas.php`. "Pautas esperando" e "Resumo do dia" não ficam abertos no painel: são registrados já resolvidos, uma vez por chave. A métrica de alcance do Facebook usa `post_impressions_unique`; se a Meta recusar uma métrica, o aviso vai para o log uma vez por dia.

Gráficos em SVG desenhado pelo próprio painel, sem biblioteca externa. Seguem as cores de `08-painel-e-design.md`. Na hora de construir, use a skill de visualização de dados, se estiver disponível.

## E-mails de alerta (Brevo)

### Configuração (Ajustes › E-mail)
Só três campos e um botão:
- Chave de API do Brevo (fica criptografada);
- Remetente: `contato@cassianogalvao.com.br`, com o nome exibido "Rede de Portais";
- Enviar alertas para: `cassianogalvao2020@gmail.com`;
- botão "Enviar e-mail de teste".

O remetente precisa estar verificado no Brevo, de preferência com o domínio autenticado (SPF e DKIM). Ver `11-hospedagem-e-instalacao.md`.

**Envio (`app/Email.php`):** `POST https://api.brevo.com/v3/smtp/email` com os cabeçalhos `api-key` e `content-type: application/json`. O corpo leva `sender {name, email}`, `to [{email}]`, `subject`, `htmlContent` e `textContent`. Template de e-mail simples: logo da rede em texto, mensagem, botão "Abrir no painel" e rodapé com o horário.

### Quando avisar (`app/Alertas.php`)

| Tipo | Quando | Chave anti-repetição |
|---|---|---|
| Conexão perdida | Token da Meta inválido num portal | `token:portal:{id}` |
| Publicação falhou | Erro definitivo de publicação. Agrupado: um e-mail a cada 30 minutos com a lista | `publicacao:{janela}` |
| Fonte falhando | 5 erros seguidos numa fonte | `fonte:{id}` |
| Agendador parado | Um cron detecta que o outro não roda há muito tempo (ver acima) | `cron:{nome}` |
| Limite de IA | 80% do teto mensal, e de novo ao chegar a 100% | `ia:{mes}:{80\|100}` |
| Limite do Instagram | Conta com 45 ou mais publicações em 24 horas | `iglimite:portal:{id}:{dia}` |
| Pautas esperando | Há pautas `nova` ou `em_revisao`. No máximo a cada 3 horas, entre 7h e 22h (configurável; pode desligar) | `pautas:{dia}:{bloco3h}` |
| Resumo do dia | Às 21h, se ligado: posts do dia por portal, alcance e erros | `resumo:{dia}` |

**Regras:**
- Um alerta com a mesma chave aberta não é reenviado.
- Quando a condição some (por exemplo, o token voltou a funcionar), o alerta é fechado e pode ser aberto de novo no futuro.
- **Teto de 20 e-mails por dia.** Depois disso, os alertas só aparecem no painel.
- Todo alerta aparece também no painel, com contador na navegação e lista em Monitorar › Saúde. O dono pode marcá-lo como resolvido.
