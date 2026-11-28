# Instruções para quem programa neste repositório

Este arquivo vale para qualquer pessoa ou modelo de IA (Claude Opus, Sonnet ou outro) que for construir ou alterar o sistema.

## Antes de escrever código

1. Leia `docs/00-visao-geral.md` e o documento da fase em que vai trabalhar (`docs/12-fases-e-criterios.md` indica quais).
2. A especificação em `docs/` é a fonte da verdade. Se o código precisar divergir dela, **atualize o documento no mesmo commit** e explique o motivo na mensagem do commit.
3. Trabalhe uma fase por vez. Não comece a fase seguinte sem cumprir os critérios de pronto da atual.

## Regras fixas do projeto

- **Stack:** PHP 8.1+ (a hospedagem tem 8.x), MySQL 5.7+/MariaDB 10.3+, HTML, CSS e JavaScript puros.
  - Proibido: WordPress, frameworks PHP (Laravel, Symfony), Composer, Node/npm no servidor, jQuery, frameworks de CSS (Bootstrap, Tailwind).
  - Bibliotecas JS de terceiros só quando a especificação pedir. Elas ficam copiadas em `painel/assets/vendor/` com a licença ao lado, nunca por CDN.
- **Hospedagem compartilhada:** nada de processos permanentes. Todo trabalho de fundo roda em scripts de `cron/`, curtos (menos de 50 segundos por execução), processando poucos itens por vez e protegidos por trava (`flock`) para não rodarem duas vezes ao mesmo tempo.
- **Banco:** sempre PDO com parâmetros (`Db::all`, `Db::one`, `Db::insert`…). Nunca concatenar dados do usuário em SQL. Nomes de coluna em `Db::insert/update` vêm de listas fixas no código. Datas são geradas em PHP com `agora()`, não com `NOW()`, para manter um fuso só.
- **Mudanças no banco:** qualquer alteração de tabela vira um arquivo novo em `database/migracoes/AAAAMMDD_descricao.sql` e também é refletida em `database/schema.sql` e em `docs/02-banco-de-dados.md`.
- **Segurança:**
  - Toda página do painel chama `exigir_login()`.
  - Todo formulário e toda chamada `fetch` que altera dados valida CSRF (`csrf_campo()` e `csrf_validar()`).
  - Toda saída em HTML passa por `e()`.
  - Tokens e chaves de API ficam criptografados (`criptografar()`/`descriptografar()`, ou `cfg_salvar(..., true)`).
  - Imagens enviadas são redesenhadas pelo GD antes de salvar (`salvar_imagem_enviada`).
  - A pasta `uploads/` não executa PHP (`.htaccess`).
- **Textos da interface** em português do Brasil: frases curtas, verbos diretos, sem jargão técnico. Siga o vocabulário de `docs/08-painel-e-design.md` (por exemplo, "Aprovar e agendar", nunca "Submit").
- **Código:** `declare(strict_types=1);` em todo arquivo PHP. Funções e variáveis em português, sem acento (`gerar_versoes`, `$portalId`). Um arquivo por responsabilidade em `app/`. Comentários só onde a intenção não for óbvia.
- **Integrações externas** (Meta, provedores de IA, Brevo, busca de imagens) ficam sempre atrás de uma classe própria em `app/`, para dar para testar com respostas simuladas e trocar de provedor sem mexer no resto.
- **Erros:** nunca mostrar stack trace na tela fora do modo debug. Registrar com `registrar_log()` e, se a regra de `docs/09-monitoramento-e-alertas.md` mandar, avisar por e-mail.

## Como testar sem a hospedagem

- PHP embutido: `php -S localhost:8000 -t painel`.
- Banco de teste: `config.php` com `'driver' => 'sqlite'` só serve para testes rápidos de lógica. O alvo real é MySQL, então rode `database/schema.sql` num MySQL/MariaDB local antes de dar uma fase por pronta.
- Integrações: cada classe de integração aceita um "modo simulado" (ver `docs/01-arquitetura.md`) que devolve respostas gravadas em `testes/respostas/`.

## Ao terminar uma tarefa

- Atualize a seção "Estado atual" do `README.md`.
- Marque o que foi entregue em `docs/12-fases-e-criterios.md`.
- Mensagem de commit em português, no imperativo: "Adiciona cadastro de portais".
