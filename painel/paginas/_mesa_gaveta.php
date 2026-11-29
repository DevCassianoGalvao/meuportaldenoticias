<?php
declare(strict_types=1);
/** Gaveta de edição da versão, busca de fotos, prévia do agendamento e aviso com "Desfazer". Preenchidos por assets/js/mesa.js. */
?>
<aside class="gaveta" id="gaveta" aria-labelledby="gaveta-t" hidden tabindex="-1">
    <header class="gaveta__cabeca">
        <h2 id="gaveta-t" data-g-portal></h2>
        <button class="botao botao--pequeno" type="button" data-fechar-gaveta>Fechar</button>
    </header>
    <div class="gaveta__corpo">
        <p class="aviso aviso--atencao" data-g-somente-leitura hidden>Esta versão já saiu ou está saindo. Para mudar, edite direto no Instagram ou no Facebook.</p>

        <div class="gaveta__previas">
            <div>
                <div class="gaveta__palco" data-g-feed title="Arraste a foto para ajustar o enquadramento"></div>
                <p class="ajuda">Feed. Arraste a foto para enquadrar.</p>
            </div>
            <div>
                <div class="gaveta__palco gaveta__palco--story" data-g-story></div>
                <p class="ajuda">Stories</p>
            </div>
        </div>

        <ul class="avisos-versao" data-g-alertas></ul>

        <div class="campo">
            <label for="g-titulo">Título do card</label>
            <textarea id="g-titulo" rows="2" maxlength="200" data-g-campo="titulo_card"></textarea>
            <p class="campo__ajuda"><span data-g-contador="titulo_card"></span> de 90 caracteres</p>
        </div>
        <div class="campo">
            <label for="g-legenda">Legenda</label>
            <textarea id="g-legenda" rows="12" maxlength="2200" data-g-campo="legenda"></textarea>
            <p class="campo__ajuda"><span data-g-contador="legenda"></span> caracteres. O Instagram aceita até 2.200.</p>
        </div>
        <div class="campo">
            <label for="g-comentario">Primeiro comentário</label>
            <textarea id="g-comentario" rows="2" maxlength="500" data-g-campo="primeiro_comentario"></textarea>
        </div>
        <div data-g-site hidden>
            <div class="campo">
                <label for="g-titulo-site">Título no site</label>
                <input id="g-titulo-site" maxlength="300" data-g-campo="titulo_site">
            </div>
            <div class="campo">
                <label for="g-corpo-site">Texto no site</label>
                <textarea id="g-corpo-site" rows="8" data-g-campo="corpo_site"></textarea>
                <p class="campo__ajuda">Aceita &lt;p&gt;, &lt;h2&gt;, &lt;ul&gt;, &lt;li&gt;, &lt;strong&gt; e &lt;blockquote&gt;.</p>
            </div>
        </div>

        <fieldset class="grupo">
            <legend>Foto desta versão</legend>
            <ul class="fotos__lista fotos__lista--escolha" data-g-fotos></ul>
            <p class="ajuda" data-g-foto-origem></p>
            <div class="campo">
                <label for="g-foto_credito">Crédito da foto</label>
                <input id="g-foto_credito" maxlength="120" data-g-campo="foto_credito" placeholder="Ex.: João Silva/Prefeitura de Nova Friburgo">
                <p class="campo__ajuda">Aparece como "Foto: …" no site e no fim da legenda. Deixe em branco para não creditar.</p>
            </div>
            <div class="acoes">
                <?php if (Fotos\Busca::ligada()): ?><button class="botao botao--pequeno" type="button" data-buscar-fotos data-para-versao>Buscar fotos</button><?php endif; ?>
                <label class="botao botao--pequeno botao--arquivo">Enviar foto<input type="file" accept="image/jpeg,image/png,image/webp" data-enviar-foto data-para-versao hidden></label>
            </div>
        </fieldset>

        <fieldset class="grupo grupo--linha">
            <legend>Reescrever esta versão</legend>
            <label class="so-leitor" for="g-tom-refazer">Tom</label>
            <select id="g-tom-refazer" data-g-tom></select>
            <button class="botao botao--pequeno" type="button" data-g-refazer>Reescrever esta versão</button>
        </fieldset>
    </div>
    <footer class="gaveta__rodape">
        <button class="botao botao--primario" type="button" data-g-salvar>Salvar versão</button>
        <span class="ajuda" data-g-status role="status"></span>
    </footer>
</aside>

<dialog class="dialogo dialogo--largo" id="dlg-busca" aria-labelledby="dlg-busca-t">
    <form data-form-busca>
        <div class="dialogo__corpo">
            <h2 id="dlg-busca-t">Buscar fotos</h2>
            <div class="busca__linha">
                <label class="so-leitor" for="b-termos">O que buscar</label>
                <input id="b-termos" name="termos" maxlength="120" required>
                <button class="botao" type="submit">Buscar</button>
            </div>
            <p class="ajuda"><?= cfg('busca_provedor', '') === 'pixabay'
                ? 'Escreva o assunto em português, como "atleta correndo". O painel traduz para o inglês do Pixabay. As fotos têm licença livre e o crédito vai junto.'
                : 'Fotos da internet quase sempre têm dono. Confira a origem antes de escolher. A foto só é baixada quando você escolhe.' ?></p>
            <ul class="busca__resultados" data-resultados aria-live="polite"></ul>
        </div>
        <div class="dialogo__rodape">
            <button class="botao" type="button" data-fechar>Fechar</button>
        </div>
    </form>
</dialog>

<dialog class="dialogo dialogo--largo" id="dlg-agenda" aria-labelledby="dlg-agenda-t">
    <div class="dialogo__corpo">
        <h2 id="dlg-agenda-t" data-agenda-titulo>Agendando</h2>
        <p data-agenda-progresso role="status"></p>
        <ol class="plano" data-plano></ol>
    </div>
    <div class="dialogo__rodape">
        <a class="botao" data-ir-agenda hidden>Ver na Agenda</a>
        <button class="botao botao--primario" type="button" data-fechar-agenda>Fechar</button>
    </div>
</dialog>

<div class="desfazer" data-desfazer hidden role="status">
    <span data-desfazer-texto></span>
    <button class="botao botao--pequeno" type="button" data-desfazer-botao>Desfazer</button>
</div>

<div class="area-conversao" aria-hidden="true" data-area-conversao></div>
