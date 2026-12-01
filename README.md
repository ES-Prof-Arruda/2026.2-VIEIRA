# MarketAuto

Controle de acesso e prevenção de perdas para mercados autônomos.

Um ESP32 vigia a porta e a prateleira, um servidor PHP com PostgreSQL decide quem pode entrar e sair, e o cliente faz tudo pelo celular. A porta de saída só é liberada quando a compra está paga e sem pendências.

## O problema

Mercados autônomos não têm funcionário. As perdas vêm de três situações, e cada parte do sistema responde a uma delas:

| Situação | Como o MarketAuto responde |
| --- | --- |
| O cliente sai sem pagar | A saída só é liberada com a compra paga e sem pendências |
| O cliente paga só uma parte | O que sai da prateleira entra no carrinho sozinho, pelo peso |
| A porta fica aberta | Buzzer aos 5 s e voz “Por favor, feche a porta” aos 15 s, até fechar |

## Como funciona

1. **Cadastro e login.** O cliente cria a conta no celular.
2. **QR Code na porta.** A tela da porta, servida pelo ESP32, mostra um QR Code que vale 120 s e só pode ser usado uma vez.
3. **Entrada.** O cliente lê o QR. O servidor manda o ESP32 liberar a entrada, e o ESP32 espera a primeira abertura da porta por até 20 s. Quando a porta abre e fecha, a compra começa.
4. **Compra.** Produto tirado da prateleira entra no carrinho sozinho, pela balança. Produto devolvido sai. Os demais produtos são escaneados pela câmera do celular.
5. **Pagamento.** O cliente encerra a compra e paga (Pix ou cartão, simulados).
6. **Saída.** O cliente lê o QR de novo. Com a compra paga, a saída é liberada com a mesma regra da porta; quando a porta fecha, a visita termina. Com pendência, aparece “Saída bloqueada”.

Se a porta ficar aberta depois de uma liberação, o alarme segue esta regra:

| Tempo desde a abertura | O que acontece |
| --- | --- |
| 0 a 5 s | A tela da porta pede, em amarelo, para fechar |
| 5 a 15 s | Buzzer intermitente (200 ms ligado, 200 ms desligado) e tela vermelha |
| Depois de 15 s | A tela toca “Por favor, feche a porta”, repetindo 4 s depois de cada fala |

## Arquitetura

```
 Sensores e buzzer ──GPIO──> ESP32 ──300 ms──> Tela da porta
                               │  ▲                 │
          avisos com X-Chave   │  │ /abrir,         │ o cliente
                               ▼  │ /liberar-saida  │ lê o QR
                   Servidor PHP + PostgreSQL        │
                               ▲                    │
                API em JSON    │                    │
                + login        ▼                    │
                         App no celular <───────────┘
```

- **ESP32:** lê o sensor da porta e a balança, toca o buzzer e serve a tela da porta. Ele mede e avisa; não guarda o estado da compra.
- **Servidor PHP + PostgreSQL:** guarda clientes, sessões de compra, carrinho, pagamentos, pendências e eventos. É quem decide quem entra e quem sai.
- **App no celular:** site responsivo com cadastro, leitor de QR, carrinho, escaneamento e pagamento.
- **Tela da porta:** página gravada dentro do firmware, aberta num celular, tablet ou notebook ao lado da porta.

## Hardware

| Componente | Função | Ligação no ESP32 |
| --- | --- | --- |
| ESP32 DevKit (DOIT ESP32 DEVKIT V1) | Controlador, Wi-Fi e servidor da tela da porta | USB 5 V |
| Célula de carga 20 kg | Pesa a prateleira | E+ vermelho, E− preto, A− branco, A+ verde, no HX711 |
| Módulo HX711 | Amplifica e converte o sinal da célula (24 bits) | DT → GPIO13, SCK → GPIO14, VCC → 3V3, GND → GND |
| Sensor magnético MC-38 | Porta aberta ou fechada | Um fio no GPIO19, outro no GND (pull-up interno: fechada = LOW) |
| Buzzer passivo | Alarme de porta aberta | + no GPIO18, − no GND |

A maquete não tem fechadura: a liberação da porta é lógica. O ESP32 autoriza a passagem e vigia a porta até ela fechar.

## Estrutura de pastas

```
MarketAuto/
├── banco.sql                      cria o banco marketauto e todas as tabelas
├── app/                           raiz do servidor PHP
│   ├── index.php                  painel do cliente
│   ├── login.php, registrar.php   entrada e cadastro
│   ├── leitor.php                 tela aberta ao ler o QR da porta
│   ├── compra.php                 carrinho, escaneamento e pagamento
│   ├── etiquetas.php              etiquetas com o código dos produtos
│   ├── assets/                    CSS, JavaScript e fontes do app
│   ├── vendor/                    jsQR (leitura) e qrcode (geração)
│   └── api/
│       ├── rota.php               ponto de entrada da API (?acao=...)
│       ├── config.php             banco, endereço e chave do ESP32
│       ├── db.php, resposta.php   conexão e respostas em JSON
│       ├── sessao.php             regras da sessão de compra e da porta
│       ├── prateleira.php         eventos da balança e carrinho
│       └── acoes/                 uma ação da API por arquivo
└── firmware/marketauto_esp32/
    ├── marketauto_esp32.ino       firmware do ESP32
    ├── pagina_embutida.h          tela da porta em bytes (gerado)
    ├── gerar_embutido.py          gera o pagina_embutida.h a partir de data/
    └── data/                      porta.html, CSS, fontes, QR e áudio
```

As pastas `assets/` e `vendor/` na raiz são cópias antigas e não são usadas: o servidor PHP usa a pasta `app/`, e a tela da porta usa `firmware/marketauto_esp32/data/`.

## Requisitos

- **PHP 8** com as extensões `pdo_pgsql`, `curl` e `mbstring`.
- **PostgreSQL**.
- **Arduino IDE** com o pacote de placas ESP32 e a biblioteca **HX711** (Bogdan Necula).
- **Python 3**, para gerar o `pagina_embutida.h`.
- Uma rede Wi-Fi de **2,4 GHz** em comum para o PC, o ESP32, a tela da porta e o celular do cliente.

## Instalação

### 1. Banco de dados

```
psql -U postgres -f banco.sql
```

O script cria o banco `marketauto`, se ainda não existir, e todas as tabelas. Pode ser rodado de novo sem apagar dados.

### 2. Configuração do servidor (`app/api/config.php`)

| Constante | O que colocar |
| --- | --- |
| `BANCO_DSN`, `BANCO_USUARIO`, `BANCO_SENHA` | Acesso ao PostgreSQL |
| `ESP32_URL` | Endereço do ESP32, por exemplo `http://10.38.139.12` |
| `ORIGENS_PERMITIDAS` | O mesmo endereço do ESP32 (a tela da porta chama a API) |
| `ESP32_CHAVE` | A mesma chave da constante `CHAVE` do firmware |

### 3. Servidor PHP

Na pasta do projeto:

```
php -S 0.0.0.0:80 -t app
```

Use `0.0.0.0`, não `localhost`: o ESP32 e os celulares precisam alcançar o PC pela rede. Se o firewall do PCOS perguntar, permita as conexões. Para descobrir o IP do PC:

```
ipconfig getifaddr en0
```

### 4. Firmware

No topo do `marketauto_esp32.ino`:

| Constante | O que colocar |
| --- | --- |
| `WIFI_NOME`, `WIFI_SENHA` | A rede Wi-Fi de 2,4 GHz |
| `SERVIDOR` | O IP do PC, por exemplo `http://10.38.139.134/` |
| `CHAVE` | A mesma `ESP32_CHAVE` do `config.php` |
| `USAR_IP_FIXO`, `ULTIMO_OCTETO` | Final fixo do IP do ESP32 na rede, por exemplo `12` → `10.38.139.12` |

Se alterar algo em `data/` (como o `porta.html`), gere o arquivo embutido de novo:

```
python3 firmware/marketauto_esp32/gerar_embutido.py
```

Na Arduino IDE, escolha a placa **DOIT ESP32 DEVKIT V1** e grave. Abra o monitor serial a **115200** e digite `i` para ver o IP do ESP32 e `n` para testar a conexão com o servidor.

### 5. Tela da porta

Abra `http://<IP do ESP32>` num celular, tablet ou notebook ao lado da porta. Para a voz tocar sozinha, o navegador precisa permitir reprodução automática para esse endereço; sem isso, aparece um aviso de som bloqueado.

## Preparar a balança

Faça nesta ordem, pelo monitor serial:

1. Prateleira vazia → `t` (tara).
2. Coloque um objeto de peso conhecido, espere estabilizar e digite `c<gramas>`, por exemplo `c231`. **O peso precisa estar em cima antes de digitar o comando.**
3. Retire o objeto → `t`.
4. Para cada produto: `m<nome> = <preço> = <quantidade>`, por exemplo `m Cafe = 8,90 = 10`. Com o produto fora da prateleira, coloque e retire de 5 a 10 vezes em posições diferentes; `u` desfaz a última amostra e `s` termina.
5. `a` mostra se algum par de produtos pode ser confundido pelo peso.

O fator de calibração e o zero ficam salvos no banco. Ao ligar, o ESP32 busca os dois e continua de onde parou.

## Comandos do monitor serial

| Comando | O que faz |
| --- | --- |
| `t` | Tara: zera a balança e a memória da prateleira |
| `c<gramas>` | Calibra com um peso conhecido |
| `m<nome>=<preço>=<qtd>` | Treina e cadastra um produto |
| `u` / `s` | Desfaz a última amostra / termina o treino |
| `p` | Mostra a prateleira e confere a memória |
| `l` / `e` / `z` | Lista o catálogo / lista os eventos / apaga os eventos |
| `r<nome>` | Remove um produto |
| `w sim` | Apaga todos os produtos |
| `q<nome> <qtd>` | Corrige a quantidade de um produto |
| `x` | Limpa os objetos não identificados |
| `a` | Analisa produtos confundíveis |
| `v` / `d` | Liga ou desliga a leitura contínua / o monitor de deriva |
| `i` / `n` | Mostra a rede / testa a conexão com o servidor |
| `1` / `2` | Libera a entrada / a saída sem QR, para testar a porta |
| `3` | Testa o buzzer por 2 s |
| `h` | Mostra a ajuda |

## Rotas do ESP32

| Rota | Quem chama | Pede `X-Chave` |
| --- | --- | --- |
| `/abrir?sessao=N` | Servidor PHP, QR de entrada válido | Sim |
| `/liberar-saida?sessao=N` | Servidor PHP, QR de saída válido | Sim |
| `/status`, `/prateleira`, `/tarar` | Diagnóstico | Sim |
| `/porta-estado` | Tela da porta, a cada 300 ms | Não |
| `/` e arquivos | Navegador da tela da porta | Não |

## Como a balança reconhece um produto

1. O ESP32 guarda as 10 últimas leituras e só considera o peso parado quando o desvio-padrão delas fica abaixo de 1 g. Um esbarrão não gera evento.
2. Com o peso parado, compara com o último peso parado. Mudanças menores que 8 g são ignoradas.
3. Testa as hipóteses (1 a 3 unidades de um produto, ou um par de produtos) e calcula para cada uma o z, quantos desvios-padrão a medição está do esperado. Fica com a de menor z, desde que seja no máximo 3.
4. Se nenhuma hipótese serve, registra “não identificado”.

## Robustez

- **Fila de eventos:** o ESP32 guarda até 16 avisos e reenvia a cada 5 s se o servidor não responder.
- **Sem duplicação:** cada aviso tem um `id_evento` único, e o servidor ignora repetições.
- **Autenticação:** os avisos do ESP32 e os comandos do PHP levam a chave no cabeçalho `X-Chave`.
- **Página da porta inteira:** `WiFi.setSleep(false)` e envio em blocos de 1 KB, para a página não chegar cortada.
- **Sem `delay()` no `loop()`:** porta, balança e rede são atendidas ao mesmo tempo.

## Rede no dia da apresentação

Sem acesso ao Wi-Fi da faculdade, use o roteador do celular:

1. Ligue o roteador na banda de **2,4 GHz** (no iPhone, ative **Maximizar Compatibilidade**).
2. Conecte o PC, a tela da porta e o celular do cliente nessa rede.
3. Confira o IP do PC (`ipconfig getifaddr en0`) e, se mudou, atualize o `SERVIDOR` no firmware e grave de novo.
4. Confira o IP do ESP32 com `i` e, se mudou, atualize o `config.php`.
5. No iPhone, a rede só vai de `.1` a `.14`: use um `ULTIMO_OCTETO` dentro dessa faixa.

Ordem para ligar: roteador do celular, PC e servidor PHP, e por último o ESP32.

## Problemas comuns

| Sintoma | Causa provável |
| --- | --- |
| “Nao alcancou o servidor” no serial | IP do PC mudou, PHP iniciado com `localhost` ou firewall bloqueando |
| Tela da porta não abre | IP do ESP32 diferente do esperado (confira com `i`) ou aparelho em outra rede |
| Sem voz na tela da porta | Navegador bloqueando a reprodução automática |
| Fator de calibração muito pequeno (ex.: −0,02) | Comando `c` digitado antes de colocar o peso, prateleira encostando em algo ou fio de sinal frouxo |
| Peso oscilando ou produto não reconhecido | Calibração errada ou produto treinado com outro fator: refaça `t`, `c` e `m` |
| “HX711 nao responde” | Confira DT, SCK, VCC e GND |

## Limitações

- Sem fechadura: a liberação da porta é lógica.
- Um cliente por vez na loja.
- O sensor percebe a porta, não as pessoas.
- Produtos de mesmo peso se confundem.
- Uma prateleira só.
- Pagamento simulado.
