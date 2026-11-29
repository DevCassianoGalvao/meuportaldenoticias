# 11 — Hospedagem e instalação (cPanel Napoleon)

Passo a passo para o dono. Siga na ordem.

## 1. Banco de dados
1. cPanel › **Bancos de dados MySQL®**: crie o banco (ex.: `usuario_rede`).
2. Crie um usuário com uma senha forte.
3. Adicione o usuário ao banco com **Todos os privilégios**.
4. Anote o nome do banco, o usuário e a senha.

## 2. Domínio do painel
1. cPanel › **Domínios** › Criar domínio: `meuportaldenoticias.online`. A raiz pode ficar na pasta que o cPanel sugere (`/home/USUARIO/meuportaldenoticias.online`).
2. Instale o certificado (veja a seção 14 se usar a Cloudflare; sem ela, rode o AutoSSL em **SSL/TLS Status**).

> O painel **precisa** de HTTPS público: o Facebook só aceita voltar do login para um endereço HTTPS, e o Instagram baixa os cards por esse endereço.

## 3. Enviar os arquivos
- **Pelo Git do cPanel (recomendado):**
  1. cPanel › **Git™ Version Control** › Criar, clonando `https://github.com/DevCassianoGalvao/meuportaldenoticias.git` **para a pasta raiz do domínio** (`/home/USUARIO/meuportaldenoticias.online`). A pasta precisa estar vazia.
  2. O `.htaccess` da pasta manda todo endereço para `painel/`: `https://meuportaldenoticias.online/` abre o painel, e nada fora de `painel/` (config.php, app/, storage/, .git/) pode ser aberto pelo navegador. Se preferir, troque a raiz do domínio para `.../painel`; funciona igual.
  3. Se o repositório for privado, adicione a chave SSH do cPanel como *Deploy key* no GitHub.
  4. Para atualizar: "Pull or Deploy" › **Update from Remote**. Para atualizar sozinho, use o cron da seção 7.
- **Por arquivo:** baixe o `.zip` do repositório, envie pelo Gerenciador de Arquivos para a pasta raiz do domínio e extraia.

## 4. Ajustes do PHP
cPanel › **Selecionar versão do PHP** (ou MultiPHP INI Editor), para o painel:
- PHP 8.1 ou superior;
- extensões: `pdo_mysql`, `curl`, `gd`, `mbstring`, `openssl`, `dom`, `simplexml`, `fileinfo`, `iconv` e `intl`;
- `upload_max_filesize = 12M`, `post_max_size = 16M`, `memory_limit = 256M` e `max_execution_time = 180` (gerar as versões de 10 portais com a IA pode levar mais de um minuto).

## 5. Configuração
Abra `https://meuportaldenoticias.online/`. Sem o `config.php`, o painel abre a tela de configuração (`painel/configurar.php`): informe o nome do banco, o usuário e a senha (o banco tem de ser o do próprio servidor, `localhost`) e o endereço do painel. O painel confere o banco, gera a `chave_app` sozinho, grava o `config.php` com permissão 600 e mostra a chave uma vez. **Guarde a chave.** Se ela mudar, os tokens salvos deixam de abrir.

Também dá para fazer à mão: copie `config.exemplo.php` para `config.php` e preencha.

## 6. Instalador
1. Abra `https://painel.SEUDOMINIO.com.br/instalar.php`. Ele confere:
   - a versão do PHP e as extensões;
   - a permissão de escrita em `painel/uploads` e `storage`;
   - a conexão com o banco;
   - se a URL pública responde por HTTPS.
2. Crie seu usuário (nome, e-mail e senha). O instalador também pede a **senha do banco** que está no `config.php`: assim, só quem tem acesso ao servidor consegue instalar.
3. O instalador cria as tabelas, carrega as editorias e se trava sozinho (arquivo `storage/instalado.lock`).

## 7. Cron
cPanel › **Cron Jobs**. Troque `USUARIO` pelo seu usuário. O instalador mostra o caminho certo do PHP; normalmente é `/usr/local/bin/php`.

```
* * * * *     /usr/local/bin/php /home/USUARIO/rede/cron/publicar.php  >/dev/null 2>&1
*/5 * * * *   /usr/local/bin/php /home/USUARIO/rede/cron/coletar.php   >/dev/null 2>&1
*/15 * * * *  /usr/local/bin/php /home/USUARIO/rede/cron/metricas.php  >/dev/null 2>&1
10 7 * * *    /usr/local/bin/php /home/USUARIO/rede/cron/tokens.php    >/dev/null 2>&1
30 3 * * *    /usr/local/bin/php /home/USUARIO/rede/cron/limpeza.php   >/dev/null 2>&1
0 4 * * 0     /usr/local/bin/php /home/USUARIO/rede/cron/backup.php    >/dev/null 2>&1
*/10 * * * *  cd /home/USUARIO/rede && /usr/local/cpanel/3rdparty/bin/git pull --ff-only -q >/dev/null 2>&1
```

A última linha atualiza o painel com o GitHub a cada 10 minutos. Na Napoleon, troque `/home/USUARIO/rede` por `/home/USUARIO/meuportaldenoticias.online`. Mudanças no banco (`database/migracoes/`) entram sozinhas: o painel aplica as que faltam no primeiro acesso depois da atualização (`app/Migracoes.php`).

Para conferir: depois de alguns minutos, Monitorar › Saúde do sistema mostra "Rodando" em cada script.

## 8. Meta (Instagram e Facebook)
1. **Gerenciador de Negócios** (business.facebook.com): crie um, se ainda não tiver, e adicione as Páginas dos portais.
2. **Cada Instagram:** no app, Configurações › Tipo de conta › mude para **Profissional › Empresa** e ligue à Página do portal (Central de Contas).
3. **App:** em developers.facebook.com › Meus apps › Criar app › tipo **Empresa**.
   - Adicione **Login do Facebook** e, nas configurações dele, coloque em "URIs de redirecionamento do OAuth válidos": `https://painel.SEUDOMINIO.com.br/index.php?p=meta-retorno`.
   - Adicione **Instagram** (API com Login do Facebook).
   - Em Configurações › Básico, preencha o domínio do app (`painel.SEUDOMINIO.com.br`) e a URL da política de privacidade (pode ser a página de privacidade de um dos sites).
   - Copie o **ID do app** e a **Chave secreta**.
4. **No painel:** Ajustes › Meta › cole o ID e a chave › **Conectar com Facebook** › marque todas as Páginas › autorize.
5. Em cada portal › Redes › escolha a Página e o Instagram › Testar conexão.

## 9. Brevo (e-mails de alerta)
1. Em brevo.com, abra **Remetentes, domínios e IPs** e adicione e verifique `contato@cassianogalvao.com.br`.
2. De preferência, autentique o domínio `cassianogalvao.com.br`: o Brevo mostra os registros SPF e DKIM, que você cria na Zona DNS do cPanel.
3. Em **SMTP e API › Chaves de API**, gere uma chave.
4. No painel, abra Ajustes › E-mail, cole a chave e clique em **Enviar e-mail de teste**.

## 10. IA
1. Crie a chave no console do provedor escolhido (Anthropic, OpenAI ou Google AI Studio).
2. No painel, abra Ajustes › IA, cole a chave, escolha o provedor e o modelo, preencha o teto mensal e clique em **Testar conexão**.

## 11. Sites dos portais (quando quiser)
1. cPanel › Domínios › Criar domínio `portal.com.br`, com raiz em `/home/USUARIO/rede/site`, e rode o AutoSSL.
2. No painel, abra o portal › Site › ligue, preencha o domínio e revise as páginas institucionais.

## 12. Backup
- **Arquivos (fotos, cards, logos):** use o backup do cPanel (Backup / JetBackup, se a Napoleon oferecer). Eles ficam em `rede/painel/uploads/`.
- **Banco:** o `cron/backup.php` grava, todo domingo às 4h, uma cópia dos dados em `storage/backups/rede-AAAA-MM-DD-HHMMSS.sql.gz` e fica com as 4 últimas. Não depende do `mysqldump`. Baixe uma de vez em quando pelo Gerenciador de Arquivos.
- **Restaurar o banco** (Terminal do cPanel):
  ```
  cd /home/USUARIO/rede
  php ferramentas/restaurar.php storage/backups/rede-AAAA-MM-DD-HHMMSS.sql.gz --confirmo
  ```
  Apaga os dados atuais e carrega os do arquivo, numa transação: se algo falhar, nada muda. As tabelas precisam existir (numa conta nova, rode o instalador antes).

## 13. Permissões e segurança
- `config.php`: permissão 600. `storage/` e `painel/uploads/`: 755.
- Só `painel/` e `site/` são abertos pelo navegador (diretamente, ou pelo `.htaccess` da pasta da rede, que manda tudo para `painel/`). `app/`, `cron/`, `database/`, `storage/` e `config.php` ficam fora do alcance do navegador.
- `painel/.htaccess` força HTTPS e bloqueia as partes internas (`paginas/` e arquivos começados com `_`); `painel/uploads/.htaccess` impede rodar qualquer script enviado; `site/.htaccess` só deixa rodar o `index.php`.
- Deixe `debug` como `false` no `config.php` e o modo simulado todo desligado.

## 14. Cloudflare (opcional)
O painel e os sites funcionam atrás da Cloudflare. Para o servidor não aparecer e nada quebrar:
1. **Coloque o domínio na Cloudflare antes** de apontá-lo para a Napoleon. Assim o IP do servidor nunca fica no histórico de DNS.
2. Registros do painel e dos sites com a **nuvem laranja** (proxy). Não crie registros com nuvem cinza que apontem para o IP do servidor (`mail`, `ftp`, `cpanel`, `webmail`): eles mostram o IP. Para o e-mail `contato@` dos sites, use o **Email Routing** da Cloudflare, que encaminha para a sua caixa sem passar pelo servidor.
3. **SSL/TLS:** modo **Completo (estrito)**. O servidor precisa de um certificado: use o **certificado de origem da Cloudflare** (SSL/TLS › Servidor de origem › Criar certificado, válido por 15 anos) e instale no cPanel em SSL/TLS › Gerenciar sites SSL. Assim não é preciso tirar o proxy para o AutoSSL validar, o que mostraria o IP do servidor.
4. **Desligue o Rocket Loader** (Velocidade › Otimização): ele mexe nos scripts do painel.
5. **Deixe desligados o Bot Fight Mode e o modo "Estou sob ataque"** no domínio do painel: a Meta baixa os cards pelo painel e seria bloqueada. Nos sites, eles também atrapalham a prévia dos links no WhatsApp e no Facebook.
6. O painel já reconhece o IP real de quem acessa (cabeçalho `CF-Connecting-IP`, aceito só quando a conexão vem de uma faixa da Cloudflare). O bloqueio de login por tentativas continua valendo por pessoa, e não para todo mundo que passa pelo mesmo servidor da Cloudflare.
7. Os sites servem fotos, logos e anúncios pelo próprio domínio (`/midia/…`), sem mostrar o endereço do painel.

