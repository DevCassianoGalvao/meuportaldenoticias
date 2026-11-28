# 13 — Pendências

O que ainda falta decidir ou confirmar. Atualize esta lista conforme cada item for resolvido.

| # | Pendência | Bloqueia | Responsável |
|---|---|---|---|
| 1 | **Domínio do painel** (ex.: `painel.seudominio.com.br`, com HTTPS) | Fase 5 (o login do Facebook e o download dos cards pela Meta exigem esse endereço) | Dono |
| 2 | **Comparar as editorias com as do A Voz da Serra.** A lista atual (`database/editorias.sql`) foi montada a partir da estrutura padrão de portal de cidade e das particularidades de Nova Friburgo; o site do jornal ainda não foi analisado | Nada (a lista é editável no painel) | Próxima sessão |
| 3 | **Provedor de busca de imagens na internet** (ex.: Brave Search API, Serper, Google Programmable Search). Comparar preço, cota grátis e qualidade dos resultados de imagens. As fotos achadas na internet quase sempre têm dono, por isso a Mesa mostra a origem de cada uma antes da escolha | Fase 4 (busca na Mesa) | Decidir antes da fase 4 |
| 4 | **Preços dos modelos de IA** para o campo `ia_precos` (Claude Haiku 5.5 e Gemini 3.1 Flash-Lite; GPT-6 Luna está com US$ 0,10 por milhão de tokens de entrada e US$ 0,50 de saída). Conferir os valores atuais na página de cada provedor | Só a estimativa de custo | Fase 4 |
| 5 | **Teto mensal de gasto com IA** (valor em US$) | Nada (padrão sugerido: US$ 20) | Dono |
| 6 | **Emojis na legenda.** Padrão atual: sem emoji; o portal pode pedir nas instruções | Nada | Dono |
| 7 | **Lista dos portais iniciais:** nomes, @, cores, logos, tom e fontes de cada um | Teste real das fases 3 a 5 | Dono |
| 8 | **Contas da Meta:** Gerenciador de Negócios, Páginas e Instagrams comerciais criados | Fase 5 | Dono |
| 9 | **Brevo:** remetente `contato@cassianogalvao.com.br` verificado e domínio autenticado | Fase 6 | Dono |
| 10 | **Frequência do aviso de pautas esperando.** Sugestão: no máximo a cada 3 horas, das 7h às 22h | Nada | Dono |
| 11 | **Tema do site:** um tema base com as cores do portal na fase 7. Temas extras ficam para depois | Nada | — |
| 12 | **Testar a coleta com as fontes reais de Nova Friburgo** (Prefeitura, Câmara, g1 Região Serrana, A Voz da Serra…) por 24 horas na hospedagem e conferir uma amostra de pautas. A fase 3 foi testada só com fontes simuladas; sites reais podem pedir seletores ou bloquear leitores automáticos | Critério da fase 3 | Dono, na instalação |
