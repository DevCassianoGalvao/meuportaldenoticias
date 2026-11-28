<?php
/**
 * Copie este arquivo para "config.php" (na mesma pasta) e preencha.
 * Este arquivo fica FORA das pastas públicas, então ninguém acessa pelo navegador.
 * Passo a passo: docs/11-hospedagem-e-instalacao.md
 */
return [
    // Banco de dados criado no cPanel (Bancos de dados MySQL®)
    'db' => [
        'driver'  => 'mysql',
        'host'    => 'localhost',
        'nome'    => 'USUARIO_rede',
        'usuario' => 'USUARIO_rede',
        'senha'   => 'SENHA_DO_BANCO',
        'charset' => 'utf8mb4',
    ],

    // Endereço do painel, sem barra no final, com HTTPS. O Instagram baixa os cards por esse endereço
    // e o login do Facebook volta para ele.
    'url_base' => 'https://meuportaldenoticias.online',

    'fuso' => 'America/Sao_Paulo',

    // Frase longa e aleatória (40+ caracteres). Criptografa tokens e chaves salvos no banco.
    // Gere uma vez e NUNCA troque depois, senão os tokens salvos deixam de abrir.
    'chave_app' => 'TROQUE-ISTO-POR-UMA-FRASE-LONGA-E-ALEATORIA-COM-40-CARACTERES-OU-MAIS',

    // true só para depurar: mostra erros na tela.
    'debug' => false,

    // Modo simulado das integrações (docs/01-arquitetura.md). true = não chama o serviço real.
    'simular' => [  // brevo: grava os e-mails em storage/logs/emails-simulados.log
        'meta'   => false,
        'ia'     => false,
        'brevo'  => false,
        'busca'  => false,
        'http'   => false,   // fontes e fotos: lê testes/respostas/http/ em vez da internet
    ],

    // SÓ para testes na sua máquina, com um servidor local imitando fontes. Na hospedagem, deixe fora.
    // 'http_permitir_local' => true,
];
