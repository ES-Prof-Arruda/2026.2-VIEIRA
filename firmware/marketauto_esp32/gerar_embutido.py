import os
import sys

BASE = os.path.dirname(os.path.abspath(__file__))
DADOS = os.path.join(BASE, 'data')
SAIDA = os.path.join(BASE, 'pagina_embutida.h')

ARQUIVOS = [
    ('/porta.html', 'porta.html', 'text/html; charset=utf-8', 'HTML'),
    ('/assets/css/porta.css', 'assets/css/porta.css', 'text/css; charset=utf-8', 'CSS'),
    ('/vendor/qrcode.min.js', 'vendor/qrcode.min.js', 'application/javascript; charset=utf-8', 'JS'),
    ('/assets/fontes/poppins-latin-400-normal.woff2', 'assets/fontes/poppins-latin-400-normal.woff2', 'font/woff2', 'FONTE400'),
    ('/assets/fontes/poppins-latin-500-normal.woff2', 'assets/fontes/poppins-latin-500-normal.woff2', 'font/woff2', 'FONTE500'),
    ('/assets/fontes/poppins-latin-600-normal.woff2', 'assets/fontes/poppins-latin-600-normal.woff2', 'font/woff2', 'FONTE600'),
    ('/assets/fontes/poppins-latin-700-normal.woff2', 'assets/fontes/poppins-latin-700-normal.woff2', 'font/woff2', 'FONTE700'),
    ('/assets/audio/audio.mp3', 'assets/audio/audio.mp3', 'audio/mpeg', 'AUDIO'),
]

linhas = ['#pragma once', '', '#include <pgmspace.h>', '']
total = 0

for rota, relativo, mime, nome in ARQUIVOS:
    caminho = os.path.join(DADOS, relativo)
    if not os.path.exists(caminho):
        print('faltando: ' + caminho)
        sys.exit(1)

    conteudo = open(caminho, 'rb').read()
    total += len(conteudo)

    if rota == '/porta.html' and b'ENDERECO_SERVIDOR = ""' not in conteudo:
        print('aviso: porta.html nao tem ENDERECO_SERVIDOR = "", o firmware nao vai injetar o endereco')

    linhas.append('const size_t ARQ_%s_TAM = %d;' % (nome, len(conteudo)))
    linhas.append('const uint8_t ARQ_%s[] PROGMEM = {' % nome)

    grupo = []
    for valor in conteudo + b'\x00':
        grupo.append('0x%02x' % valor)
        if len(grupo) == 16:
            linhas.append('  ' + ','.join(grupo) + ',')
            grupo = []
    if grupo:
        linhas.append('  ' + ','.join(grupo) + ',')

    linhas.append('};')
    linhas.append('')

linhas += [
    'struct ArquivoEmbutido {',
    '  const char *caminho;',
    '  const uint8_t *dados;',
    '  size_t tamanho;',
    '  const char *tipo;',
    '};',
    '',
    'const ArquivoEmbutido ARQUIVOS[] = {',
]

for rota, relativo, mime, nome in ARQUIVOS:
    linhas.append('  { "%s", ARQ_%s, ARQ_%s_TAM, "%s" },' % (rota, nome, nome, mime))

linhas += [
    '};',
    '',
    'const size_t TOTAL_ARQUIVOS = sizeof(ARQUIVOS) / sizeof(ARQUIVOS[0]);',
    '',
]

open(SAIDA, 'w', encoding='utf-8').write('\n'.join(linhas))
print('pagina_embutida.h gerado: %d arquivos, %d bytes' % (len(ARQUIVOS), total))
