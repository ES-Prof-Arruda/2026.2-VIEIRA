#include <WiFi.h>
#include <WebServer.h>
#include <HTTPClient.h>
#include "HX711.h"
#include "pagina_embutida.h"

const char *WIFI_NOME = "";
const char *WIFI_SENHA = "";

const char *SERVIDOR = "http://IP_DO_SERVIDOR/";
const char *CHAVE = "ArrudaDarthVader";

const bool USAR_IP_FIXO = true;
const uint8_t ULTIMO_OCTETO = 12;

const int PINO_DT = 13;
const int PINO_SCK = 14;

const uint8_t PINO_SENSOR_PORTA = 19;
const uint8_t PINO_BUZZER = 18;

const bool USAR_SENSOR_PORTA = true;
const uint8_t PORTA_FECHADA_NIVEL = LOW;

const bool ALARME_SEM_LIBERACAO = false;
const unsigned long ESPERA_ABERTURA_MS = 20000;

const unsigned long PORTA_ESPERA_BUZZER_MS = 5000;
const unsigned long PORTA_ESPERA_VOZ_MS = 10000;
const unsigned long DURACAO_VOZ_MS = 2700;
const unsigned long PAUSA_VOZ_MS = 4000;
const bool BUZZER_ENTRE_VOZES = true;
const unsigned int BUZZER_FREQUENCIA = 2500;
const unsigned long BUZZER_LIGADO_MS = 200;
const unsigned long BUZZER_DESLIGADO_MS = 200;
const unsigned long ANTIRRUIDO_PORTA_MS = 50;
const size_t BLOCO_ENVIO = 1024;
const unsigned long LIMITE_ENVIO_MS = 6000;
const unsigned long TESTE_BUZZER_MS = 2000;

const uint8_t FASE_FECHADA = 0;
const uint8_t FASE_ABERTA = 1;
const uint8_t FASE_BUZZER = 2;
const uint8_t FASE_VOZ = 3;

const unsigned long ESPERA_REENVIO_MS = 5000;
const unsigned long INTERVALO_WIFI_MS = 10000;
const unsigned long ESPERA_HX711_MS = 2000;
const uint16_t TEMPO_LIMITE_HTTP = 2000;
const uint8_t FILA_TAMANHO = 16;

const unsigned long ESPERA_CATALOGO_MS = 3000;
const unsigned long INTERVALO_ZERO_MS = 60000;
const float LIMITE_ZERO_SALVAR = 2.0;
const int MAX_NOVAS_AMOSTRAS = 30;

const int JANELA = 10;
const float LIMITE_ESTAVEL = 1.0;
const float LIMITE_MUDANCA = 8.0;
const float Z_ACEITA = 3.0;
const float MARGEM_AMBIGUA = 1.0;
const float PENALIDADE_ITEM = 1.0;
const float SIGMA_ABS = 1.5;
const float SIGMA_REL = 0.015;
const float SIGMA_PADRAO_REL = 0.04;
const float FOLGA_ZERO = 5.0;
const int MAX_UNIDADES = 3;
const int MAX_PRODUTOS = 20;
const int MAX_DESCONHECIDOS = 10;
const int MAX_EVENTOS = 80;

WebServer servidor(80);
HX711 balanca;

const char *CABECALHOS_LIDOS[] = { "X-Chave" };

String servidorBase;
String prefixoEventos;
unsigned long contadorEventos = 0;

const int8_t ENVIO_OK = 1;
const int8_t ENVIO_REPETIR = 0;
const int8_t ENVIO_DESCARTAR = -1;

const char *DICA_RAIZ = "Ei dev, parece que voce vacilou na hora de subir o servidor";

float fator_calibracao = -67.60;

struct Produto {
  String nome;
  float media;
  float m2;
  int n;
  int qtd;
  int entradas;
  int saidas;
  int voltas;
};

struct Hipotese {
  int a;
  int ka;
  int b;
  int kb;
  int desc;
  float esperado;
  float sigma;
  float z;
  float score;
};

struct Atomo {
  int a;
  int ka;
  int b;
  float e;
  float s;
};

struct Evento {
  unsigned long tempo_s;
  String descricao;
  String tipo;
  float delta;
  float lido;
  float memoria;
};

Produto produtos[MAX_PRODUTOS];
int total_produtos = 0;

float desconhecidos[MAX_DESCONHECIDOS];
int total_desconhecidos = 0;

Evento eventos[MAX_EVENTOS];
int total_eventos = 0;

float janela[JANELA];
int indice_janela = 0;
int amostras = 0;

float zero_ref = 0;
float ultimo_total = 0;
bool divergente = false;
bool catalogo_pronto = false;
unsigned long proximaCargaCatalogo = 0;
float zeroRefSalvo = 0;
unsigned long ultimoZeroSalvo = 0;

float novas_amostras[MAX_NOVAS_AMOSTRAS];
int total_novas = 0;
float base_media = 0;
float base_m2 = 0;
int base_n = 0;

bool treinando = false;
int idx_treino = -1;
String nome_treino;
long preco_treino = -1;
int qtd_treino = 0;

bool abastecendo = false;
int idx_abastecer = -1;
int meta_abastecer = 0;
int colocadas_abastecer = 0;

bool imprimir_continuo = false;
bool monitor_deriva = false;
unsigned long inicio_deriva = 0;
unsigned long ultimo_print = 0;

Hipotese melhor;
Hipotese segunda;
bool tem_melhor = false;
bool tem_segunda = false;

String fila[FILA_TAMANHO];
uint8_t filaInicio = 0;
uint8_t filaFim = 0;
uint8_t filaUsados = 0;
unsigned long proximaTentativa = 0;
unsigned long proximaChecagemWifi = 0;

float acumulador = 0;
uint8_t parcial = 0;
unsigned long ultimaAmostra = 0;
bool hx711_ok = true;

bool portaAberta = false;
bool leituraPortaAnterior = false;
unsigned long mudouLeituraEm = 0;
unsigned long portaAbertaDesde = 0;
bool aguardandoAbertura = false;
unsigned long liberadaEm = 0;
bool vigiando = false;
unsigned long vigiaDesde = 0;
int8_t liberacaoTipo = -1;
long liberacaoSessao = 0;
bool buzzerSoando = false;
bool alarmeAvisado = false;
unsigned long testeBuzzerAte = 0;

String escapar(const String &texto) {
  String saida = "";
  for (unsigned int i = 0; i < texto.length(); i++) {
    char c = texto.charAt(i);
    if (c == '"' || c == '\\') {
      saida += '\\';
      saida += c;
    } else if (c == '\n') {
      saida += "\\n";
    } else {
      saida += c;
    }
  }
  return saida;
}

void enfileirar(const String &corpo) {
  if (filaUsados == FILA_TAMANHO) {
    filaInicio = (filaInicio + 1) % FILA_TAMANHO;
    filaUsados--;
    Serial.println("[fila] cheia, descartando o evento mais antigo");
  }

  fila[filaFim] = corpo;
  filaFim = (filaFim + 1) % FILA_TAMANHO;
  filaUsados++;
}

String campoTexto(const String &json, const char *nome) {
  String chave = "\"" + String(nome) + "\":\"";
  int inicio = json.indexOf(chave);
  if (inicio < 0) return "";

  String saida = "";
  for (unsigned int i = inicio + chave.length(); i < json.length(); i++) {
    char c = json.charAt(i);
    if (c == '\\' && i + 1 < json.length()) {
      i++;
      saida += json.charAt(i);
      continue;
    }
    if (c == '"') break;
    saida += c;
  }
  return saida;
}

void enviarEvento(const String &tipo, const String &camposExtras) {
  contadorEventos++;

  String corpo = "{\"tipo\":\"" + escapar(tipo) + "\"";
  corpo += ",\"id_evento\":\"" + prefixoEventos + "-" + String(contadorEventos) + "\"";

  if (camposExtras.length() > 0) {
    corpo += ",\"dados\":{" + camposExtras + "}";
  }

  corpo += "}";
  enfileirar(corpo);
}

int8_t enviarAoServidor(const String &corpo) {
  if (WiFi.status() != WL_CONNECTED) {
    return ENVIO_REPETIR;
  }

  HTTPClient http;
  String destino = servidorBase + "/api/rota.php?acao=evento";

  if (!http.begin(destino)) {
    return ENVIO_REPETIR;
  }

  http.setConnectTimeout(TEMPO_LIMITE_HTTP);
  http.setTimeout(TEMPO_LIMITE_HTTP);
  http.addHeader("Content-Type", "application/json");
  http.addHeader("X-Chave", CHAVE);

  int codigo = http.POST(corpo);
  String resposta = http.getString();
  http.end();

  if (codigo == 200) {
    Serial.println("[evento] enviado: " + corpo.substring(0, 140));
    String mensagem = campoTexto(resposta, "mensagem");
    if (mensagem.length() > 0) Serial.println("[api] " + mensagem);
    return ENVIO_OK;
  }

  Serial.println("[evento] falhou (" + String(codigo) + "): " + resposta);
  if (codigo >= 300 && codigo < 400) Serial.println("[evento] " + String(DICA_RAIZ));

  if (codigo == 400 || codigo == 409 || codigo == 413 || codigo == 422) {
    Serial.println("[evento] descartado: a API recusou o conteudo");
    return ENVIO_DESCARTAR;
  }

  return ENVIO_REPETIR;
}

void processarFila() {
  if (filaUsados == 0 || millis() < proximaTentativa) {
    return;
  }

  if (enviarAoServidor(fila[filaInicio]) != ENVIO_REPETIR) {
    filaInicio = (filaInicio + 1) % FILA_TAMANHO;
    filaUsados--;
    proximaTentativa = 0;
    return;
  }

  proximaTentativa = millis() + ESPERA_REENVIO_MS;
}

void enviarCadastro(const Produto &p) {
  String extras = "\"nome\":\"" + escapar(p.nome) + "\"";
  extras += ",\"qtd\":" + String(p.qtd);
  if (preco_treino >= 0) extras += ",\"preco_centavos\":" + String(preco_treino);
  extras += ",\"amostras\":[";
  for (int i = 0; i < total_novas; i++) {
    if (i > 0) extras += ",";
    extras += String(novas_amostras[i], 2);
  }
  extras += "]";
  enviarEvento("produto_cadastrado", extras);
  Serial.print("   Enviando ao banco: ");
  Serial.print(total_novas);
  Serial.println(" amostra(s) nova(s).");
}

void enviarSincronizacao() {
  String extras = "\"itens\":[";
  bool primeiro = true;
  for (int i = 0; i < total_produtos; i++) {
    if (!primeiro) extras += ",";
    extras += "{\"nome\":\"" + escapar(produtos[i].nome) + "\"";
    extras += ",\"qtd\":" + String(produtos[i].qtd) + "}";
    primeiro = false;
  }
  extras += "],\"desconhecidos\":[";
  for (int i = 0; i < total_desconhecidos; i++) {
    if (i > 0) extras += ",";
    extras += String(desconhecidos[i], 2);
  }
  extras += "]";
  enviarEvento("prateleira_sync", extras);
}

long zeroBrutoAtual() {
  return lround((double)balanca.get_offset() + (double)zero_ref * fator_calibracao);
}

void enviarZero() {
  enviarEvento("balanca_zerada", "\"zero_bruto\":" + String(zeroBrutoAtual()));
  zeroRefSalvo = zero_ref;
  ultimoZeroSalvo = millis();
}

void armarVigiaPorta(uint8_t indice, long sessao);

void limparJanela() {
  indice_janela = 0;
  amostras = 0;
  acumulador = 0;
  parcial = 0;
}

void adicionarLeitura(float valor) {
  janela[indice_janela] = valor;
  indice_janela = (indice_janela + 1) % JANELA;
  if (amostras < JANELA) amostras++;
}

float mediaJanela() {
  if (amostras == 0) return 0;
  float soma = 0;
  for (int i = 0; i < amostras; i++) soma += janela[i];
  return soma / amostras;
}

float desvioJanela() {
  if (amostras < 2) return 0;
  float m = mediaJanela();
  float soma = 0;
  for (int i = 0; i < amostras; i++) soma += (janela[i] - m) * (janela[i] - m);
  return sqrt(soma / (amostras - 1));
}

bool janelaEstavel() {
  return amostras == JANELA && desvioJanela() < LIMITE_ESTAVEL;
}

float totalAtual() {
  return mediaJanela() - zero_ref;
}

float desvioAmostral(const Produto &p) {
  if (p.n < 2) return 0;
  return sqrt(p.m2 / (p.n - 1));
}

float sigmaProduto(const Produto &p) {
  float piso = fmaxf(SIGMA_ABS, SIGMA_REL * p.media);
  float s = (p.n >= 3) ? desvioAmostral(p) : SIGMA_PADRAO_REL * p.media;
  return fmaxf(s, piso);
}

float sigmaDesconhecido(float w) {
  return fmaxf(SIGMA_ABS, SIGMA_PADRAO_REL * fabs(w));
}

bool produtoValido(int i) {
  return produtos[i].n > 0 && produtos[i].media > 0;
}

int buscarProduto(String nome) {
  for (int i = 0; i < total_produtos; i++) {
    if (produtos[i].nome.equalsIgnoreCase(nome)) return i;
  }
  return -1;
}

int obterOuCriarProduto(String nome) {
  int idx = buscarProduto(nome);
  if (idx >= 0) return idx;
  if (total_produtos >= MAX_PRODUTOS) return -1;
  idx = total_produtos++;
  produtos[idx] = Produto{ nome, 0, 0, 0, 0, 0, 0, 0 };
  return idx;
}

void adicionarEstatistica(Produto &p, float x) {
  p.n++;
  float d = x - p.media;
  p.media += d / p.n;
  p.m2 += d * (x - p.media);
}

void compactarProdutos() {
  int destino = 0;
  for (int i = 0; i < total_produtos; i++) {
    bool em_treino = treinando && produtos[i].nome.equalsIgnoreCase(nome_treino);
    if (produtos[i].n == 0 && produtos[i].qtd == 0 && !em_treino) continue;
    if (destino != i) produtos[destino] = produtos[i];
    destino++;
  }
  total_produtos = destino;
}

bool prateleiraVazia() {
  for (int i = 0; i < total_produtos; i++) {
    if (produtos[i].qtd > 0) return false;
  }
  return total_desconhecidos == 0;
}

float memoriaPrateleira() {
  float s = 0;
  for (int i = 0; i < total_produtos; i++) s += produtos[i].qtd * produtos[i].media;
  for (int i = 0; i < total_desconhecidos; i++) s += desconhecidos[i];
  return s;
}

float sigmaPrateleira() {
  float v = 0;
  for (int i = 0; i < total_produtos; i++) {
    float s = sigmaProduto(produtos[i]);
    v += produtos[i].qtd * s * s;
  }
  for (int i = 0; i < total_desconhecidos; i++) {
    float s = sigmaDesconhecido(desconhecidos[i]);
    v += s * s;
  }
  return sqrt(v);
}

void registrarEvento(String descricao, String tipo, float delta, float lido) {
  if (total_eventos >= MAX_EVENTOS) {
    for (int i = 1; i < MAX_EVENTOS; i++) eventos[i - 1] = eventos[i];
    total_eventos = MAX_EVENTOS - 1;
  }
  Evento &e = eventos[total_eventos++];
  e.tempo_s = millis() / 1000;
  e.descricao = descricao;
  e.tipo = tipo;
  e.delta = delta;
  e.lido = lido;
  e.memoria = memoriaPrateleira();

  String extras = "\"produto\":\"" + escapar(descricao) + "\"";
  extras += ",\"evento\":\"" + escapar(tipo) + "\"";
  extras += ",\"delta_g\":" + String(delta, 1);
  extras += ",\"lido_g\":" + String(lido, 1);
  extras += ",\"memoria_g\":" + String(e.memoria, 1);

  int idx = buscarProduto(descricao);
  if (idx >= 0) extras += ",\"qtd\":" + String(produtos[idx].qtd);

  enviarEvento("prateleira", extras);
}

String descrever(const Hipotese &h) {
  if (h.desc >= 0) return "Nao identificado (" + String(desconhecidos[h.desc], 1) + " g)";
  String s = "";
  if (h.ka > 1) s += String(h.ka) + "x ";
  s += produtos[h.a].nome;
  if (h.b >= 0) s += " + " + produtos[h.b].nome;
  return s;
}

void considerar(Hipotese h, float valor) {
  h.z = fabs(valor - h.esperado) / h.sigma;
  int itens = h.ka + h.kb + (h.desc >= 0 ? 1 : 0);
  h.score = h.z + PENALIDADE_ITEM * (itens - 1);

  if (!tem_melhor || h.score < melhor.score) {
    if (tem_melhor) {
      segunda = melhor;
      tem_segunda = true;
    }
    melhor = h;
    tem_melhor = true;
  } else if (!tem_segunda || h.score < segunda.score) {
    segunda = h;
    tem_segunda = true;
  }
}

void gerarHipoteses(float valor, bool entrando) {
  tem_melhor = false;
  tem_segunda = false;

  for (int i = 0; i < total_produtos; i++) {
    if (!produtoValido(i)) continue;
    int max_k = entrando ? MAX_UNIDADES : min(MAX_UNIDADES, produtos[i].qtd);
    float s = sigmaProduto(produtos[i]);
    for (int k = 1; k <= max_k; k++) {
      Hipotese h = { i, k, -1, 0, -1, k * produtos[i].media, sqrt((float)k) * s, 0, 0 };
      considerar(h, valor);
    }
  }

  for (int i = 0; i < total_produtos; i++) {
    if (!produtoValido(i)) continue;
    if (!entrando && produtos[i].qtd < 1) continue;
    for (int j = i + 1; j < total_produtos; j++) {
      if (!produtoValido(j)) continue;
      if (!entrando && produtos[j].qtd < 1) continue;
      float si = sigmaProduto(produtos[i]);
      float sj = sigmaProduto(produtos[j]);
      Hipotese h = { i, 1, j, 1, -1, produtos[i].media + produtos[j].media, sqrt(si * si + sj * sj), 0, 0 };
      considerar(h, valor);
    }
  }

  if (!entrando) {
    for (int u = 0; u < total_desconhecidos; u++) {
      Hipotese h = { -1, 0, -1, 0, u, desconhecidos[u], sigmaDesconhecido(desconhecidos[u]), 0, 0 };
      considerar(h, valor);
    }
  }
}

void imprimirPrateleira(float lido) {
  Serial.print("   Prateleira: ");
  bool algum = false;
  for (int i = 0; i < total_produtos; i++) {
    if (produtos[i].qtd <= 0) continue;
    if (algum) Serial.print(", ");
    Serial.print(produtos[i].qtd);
    Serial.print("x ");
    Serial.print(produtos[i].nome);
    algum = true;
  }
  for (int i = 0; i < total_desconhecidos; i++) {
    if (algum) Serial.print(", ");
    Serial.print("nao identificado ");
    Serial.print(desconhecidos[i], 1);
    Serial.print(" g");
    algum = true;
  }
  if (!algum) Serial.print("vazia");
  Serial.print(" | lido ");
  Serial.print(lido, 1);
  Serial.print(" g | memoria ");
  Serial.print(memoriaPrateleira(), 1);
  Serial.println(" g");
}

void verificarConsistencia(float lido) {
  float memoria = memoriaPrateleira();
  float limite = Z_ACEITA * sigmaPrateleira() + FOLGA_ZERO;
  float diferenca = lido - memoria;

  if (fabs(diferenca) > limite) {
    Serial.print("!! Divergencia de ");
    Serial.print(diferenca, 1);
    Serial.print(" g (limite ");
    Serial.print(limite, 1);
    Serial.println(" g). Confira a prateleira.");
    if (!divergente) registrarEvento("prateleira", "divergencia", diferenca, lido);
    divergente = true;
  } else {
    if (divergente) Serial.println("   Memoria e leitura voltaram a bater.");
    divergente = false;
  }
}

void moverProduto(int i, int k, bool entrando, float delta, float lido) {
  Produto &p = produtos[i];
  for (int u = 0; u < k; u++) {
    String tipo;
    if (entrando) {
      if (p.saidas > p.voltas) {
        tipo = "voltou";
        p.voltas++;
      } else {
        tipo = "entrou";
        p.entradas++;
      }
      p.qtd++;
    } else {
      tipo = "saiu";
      p.saidas++;
      p.qtd--;
    }
    Serial.print(">> ");
    Serial.print(p.nome);
    Serial.print(" ");
    Serial.println(tipo);
    registrarEvento(p.nome, tipo, delta, lido);
  }
}

void removerDesconhecido(int u) {
  for (int i = u + 1; i < total_desconhecidos; i++) desconhecidos[i - 1] = desconhecidos[i];
  total_desconhecidos--;
}

void aplicar(const Hipotese &h, bool entrando, float delta, float lido) {
  if (h.desc >= 0) {
    float w = desconhecidos[h.desc];
    removerDesconhecido(h.desc);
    Serial.print(">> Nao identificado (");
    Serial.print(w, 1);
    Serial.println(" g) saiu");
    registrarEvento("nao identificado", "saiu", delta, lido);
    enviarSincronizacao();
    return;
  }
  moverProduto(h.a, h.ka, entrando, delta, lido);
  if (h.b >= 0) moverProduto(h.b, h.kb, entrando, delta, lido);
}

void imprimirEstatisticaTreino() {
  Produto &p = produtos[idx_treino];
  Serial.print("   ");
  Serial.print(p.nome);
  Serial.print(": ");
  Serial.print(p.n);
  Serial.print(" amostras | media ");
  Serial.print(p.media, 1);
  Serial.print(" g | desvio ");
  Serial.print(desvioAmostral(p), 2);
  Serial.println(" g");
}

void tratarTreino(float delta) {
  if (idx_treino < 0) return;
  if (delta > 0) {
    if (total_novas >= MAX_NOVAS_AMOSTRAS) {
      Serial.println("Limite de 30 amostras por treino. Digite s para enviar.");
      return;
    }
    novas_amostras[total_novas++] = delta;
    adicionarEstatistica(produtos[idx_treino], delta);
    Serial.print("Amostra: ");
    Serial.print(delta, 1);
    Serial.println(" g");
    imprimirEstatisticaTreino();
    Serial.println("   Retire e coloque em outra posicao. u desfaz a ultima, s termina e envia ao banco.");
  } else {
    Serial.print("Retirado (");
    Serial.print(delta, 1);
    Serial.println(" g).");
  }
}

void iniciarAbastecimento(int idx, int meta) {
  abastecendo = true;
  idx_abastecer = idx;
  meta_abastecer = meta;
  colocadas_abastecer = 0;
  Serial.print("Abastecimento: coloque ");
  Serial.print(meta);
  Serial.print(" unidade(s) de ");
  Serial.print(produtos[idx].nome);
  Serial.print(" na prateleira (cerca de ");
  Serial.print(meta * produtos[idx].media, 0);
  Serial.println(" g).");
  Serial.println("   Pode colocar de uma vez ou aos poucos. s termina antes da hora.");
}

void encerrarAbastecimento() {
  if (!abastecendo) return;
  abastecendo = false;
  Produto &p = produtos[idx_abastecer];
  Serial.print("Abastecimento concluido: ");
  Serial.print(colocadas_abastecer);
  Serial.print(" de ");
  Serial.print(meta_abastecer);
  Serial.print(" unidade(s). ");
  Serial.print(p.nome);
  Serial.print(" com ");
  Serial.print(p.qtd);
  Serial.println(" na prateleira.");
  if (colocadas_abastecer != meta_abastecer) {
    Serial.println("   O banco ficou com a quantidade contada pela balanca.");
  }
  idx_abastecer = -1;
}

bool tratarAbastecimento(float delta, float total) {
  Produto &p = produtos[idx_abastecer];
  if (p.media <= 0) return false;

  int k = (int)lround(delta / p.media);
  if (k <= 0) return false;

  float sigma = sqrt((float)k) * sigmaProduto(p);
  if (fabs(delta - k * p.media) > Z_ACEITA * sigma) {
    Serial.print("Li +");
    Serial.print(delta, 1);
    Serial.print(" g, nao bate com unidades de ");
    Serial.print(p.nome);
    Serial.println(". Tratando como mudanca comum.");
    return false;
  }

  p.qtd += k;
  colocadas_abastecer += k;
  Serial.print(">> ");
  Serial.print(k);
  Serial.print("x ");
  Serial.print(p.nome);
  Serial.print(" abastecido(s) | ");
  Serial.print(colocadas_abastecer);
  Serial.print("/");
  Serial.println(meta_abastecer);
  registrarEvento(p.nome, "abastecido", delta, total);
  imprimirPrateleira(total);
  verificarConsistencia(total);

  if (colocadas_abastecer >= meta_abastecer) encerrarAbastecimento();
  return true;
}

void processarMudanca(float delta, float total) {
  if (treinando) {
    tratarTreino(delta);
    return;
  }

  if (abastecendo && delta > 0 && tratarAbastecimento(delta, total)) {
    return;
  }

  bool entrando = delta > 0;
  float valor = fabs(delta);
  gerarHipoteses(valor, entrando);

  if (!tem_melhor || melhor.z > Z_ACEITA) {
    if (entrando) {
      if (total_desconhecidos < MAX_DESCONHECIDOS) desconhecidos[total_desconhecidos++] = valor;
      Serial.print("!! Nao identificado entrou: +");
      Serial.print(valor, 1);
      Serial.println(" g. Cadastre com m<nome> ou retire.");
      registrarEvento("nao identificado", "entrou", delta, total);
      enviarSincronizacao();
    } else {
      Serial.print("!! Saida nao reconhecida: -");
      Serial.print(valor, 1);
      Serial.println(" g.");
      registrarEvento("?", "saida nao reconhecida", delta, total);
    }
    imprimirPrateleira(total);
    verificarConsistencia(total);
    return;
  }

  bool ambiguo = tem_segunda
                 && segunda.z <= Z_ACEITA
                 && segunda.score - melhor.score < MARGEM_AMBIGUA;
  String alternativa = ambiguo ? descrever(segunda) : "";

  aplicar(melhor, entrando, delta, total);

  if (ambiguo) {
    Serial.print("   [VERIFICAR: tambem pode ser ");
    Serial.print(alternativa);
    Serial.println("]");
    registrarEvento(alternativa, "alternativa", delta, total);
  }

  imprimirPrateleira(total);
  verificarConsistencia(total);
}

String descreverAtomo(const Atomo &t) {
  String s = "";
  if (t.ka > 1) s += String(t.ka) + "x ";
  s += produtos[t.a].nome;
  if (t.b >= 0) s += " + " + produtos[t.b].nome;
  return s;
}

void analisarConfusao() {
  static Atomo atomos[2 * MAX_PRODUTOS + MAX_PRODUTOS * (MAX_PRODUTOS - 1) / 2];
  int n = 0;

  for (int i = 0; i < total_produtos; i++) {
    if (!produtoValido(i)) continue;
    float s = sigmaProduto(produtos[i]);
    for (int k = 1; k <= 2; k++) {
      atomos[n++] = { i, k, -1, k * produtos[i].media, sqrt((float)k) * s };
    }
  }
  for (int i = 0; i < total_produtos; i++) {
    if (!produtoValido(i)) continue;
    for (int j = i + 1; j < total_produtos; j++) {
      if (!produtoValido(j)) continue;
      float si = sigmaProduto(produtos[i]);
      float sj = sigmaProduto(produtos[j]);
      atomos[n++] = { i, 1, j, produtos[i].media + produtos[j].media, sqrt(si * si + sj * sj) };
    }
  }

  Serial.println();
  Serial.println("Analise de confusao (margem de 3 desvios):");
  int avisos = 0;
  for (int x = 0; x < n && avisos < 20; x++) {
    for (int y = x + 1; y < n && avisos < 20; y++) {
      float distancia = fabs(atomos[x].e - atomos[y].e);
      if (distancia < Z_ACEITA * (atomos[x].s + atomos[y].s)) {
        Serial.print("  - ");
        Serial.print(descreverAtomo(atomos[x]));
        Serial.print(" (");
        Serial.print(atomos[x].e, 1);
        Serial.print(" g) ~ ");
        Serial.print(descreverAtomo(atomos[y]));
        Serial.print(" (");
        Serial.print(atomos[y].e, 1);
        Serial.println(" g)");
        avisos++;
      }
    }
  }
  if (avisos == 0) Serial.println("  Nenhuma confusao prevista.");
  Serial.println();
}

void iniciarTreino(String nome) {
  preco_treino = -1;
  qtd_treino = 0;

  int igual = nome.indexOf('=');
  if (igual >= 0) {
    String preco = nome.substring(igual + 1);
    String quantidade = "";
    nome = nome.substring(0, igual);

    int igual2 = preco.indexOf('=');
    if (igual2 >= 0) {
      quantidade = preco.substring(igual2 + 1);
      preco = preco.substring(0, igual2);
    }

    preco.trim();
    preco.replace(",", ".");
    quantidade.trim();

    if (preco.length() > 0) {
      float valor = preco.toFloat();
      if (valor < 0 || (valor == 0 && preco.charAt(0) != '0')) {
        Serial.println("Preco invalido. Use: m Cafe = 8,90 = 10");
        return;
      }
      preco_treino = lround(valor * 100.0);
    }

    if (quantidade.length() > 0) {
      long q = quantidade.toInt();
      if (q <= 0 || q > 200) {
        Serial.println("Quantidade invalida (1 a 200). Use: m Cafe = 8,90 = 10");
        return;
      }
      qtd_treino = q;
    }
  }

  nome.replace(",", " ");
  nome.trim();
  if (nome.length() == 0) {
    Serial.println("Use: m<nome> = <preco> = <quantidade>, ex: m Cafe = 8,90 = 10");
    return;
  }

  nome_treino = nome;
  treinando = true;
  idx_treino = obterOuCriarProduto(nome_treino);
  if (idx_treino < 0) {
    treinando = false;
    Serial.println("Limite de produtos atingido. Remova algum com r<nome>.");
    return;
  }

  base_media = produtos[idx_treino].media;
  base_m2 = produtos[idx_treino].m2;
  base_n = produtos[idx_treino].n;
  total_novas = 0;

  Serial.print("Treino de ");
  Serial.print(produtos[idx_treino].nome);
  Serial.println(": coloque e retire o produto varias vezes (centro, cantos, bordas).");
  if (preco_treino >= 0) {
    Serial.print("   Preco: R$ ");
    Serial.println(preco_treino / 100.0, 2);
  } else {
    Serial.println("   Sem preco informado: a API mantem o preco atual (ou 0 se for novo).");
  }
  if (qtd_treino > 0) {
    Serial.print("   Quantidade: ");
    Serial.print(qtd_treino);
    Serial.println(" unidade(s). Depois do s, coloque todas na prateleira para a balanca conferir.");
  }
  if (produtos[idx_treino].n > 0) {
    Serial.println("   Produto ja cadastrado, novas amostras serao somadas:");
    imprimirEstatisticaTreino();
  }
  Serial.println("   Recomendado: 5 a 10 amostras. u desfaz a ultima, s termina.");
}

void desfazerAmostra() {
  if (total_novas == 0) {
    Serial.println("Nenhuma amostra deste treino para desfazer.");
    return;
  }
  total_novas--;
  Produto &p = produtos[idx_treino];
  p.media = base_media;
  p.m2 = base_m2;
  p.n = base_n;
  for (int i = 0; i < total_novas; i++) adicionarEstatistica(p, novas_amostras[i]);
  Serial.println("Ultima amostra removida.");
  imprimirEstatisticaTreino();
}

void encerrarTreino() {
  treinando = false;
  int idx = buscarProduto(nome_treino);
  compactarProdutos();
  idx = buscarProduto(nome_treino);
  idx_treino = -1;

  if (idx < 0) {
    Serial.println("Treino encerrado sem amostras. Produto nao cadastrado.");
    return;
  }

  Produto &p = produtos[idx];
  Serial.print("Treino concluido: ");
  Serial.print(p.nome);
  Serial.print(" = ");
  Serial.print(p.media, 1);
  Serial.print(" g | desvio ");
  Serial.print(desvioAmostral(p), 2);
  Serial.print(" g | margem +-");
  Serial.print(Z_ACEITA * sigmaProduto(p), 1);
  Serial.print(" g | ");
  Serial.print(p.n);
  Serial.println(" amostras");
  if (p.n < 3) Serial.println("   Poucas amostras: usando margem padrao de 4%.");
  analisarConfusao();
  enviarCadastro(p);
  total_novas = 0;

  if (qtd_treino > 0) iniciarAbastecimento(idx, qtd_treino);
  qtd_treino = 0;
}

void removerProduto(String nome) {
  nome.trim();
  int idx = buscarProduto(nome);
  if (idx < 0) {
    Serial.println("Produto nao encontrado.");
    return;
  }
  if (produtos[idx].qtd > 0) {
    Serial.println("Produto ainda esta na prateleira. Retire antes ou ajuste com q.");
    return;
  }
  String nome_real = produtos[idx].nome;
  for (int i = idx + 1; i < total_produtos; i++) produtos[i - 1] = produtos[i];
  total_produtos--;
  Serial.print("Removido: ");
  Serial.println(nome_real);
  enviarEvento("produto_removido", "\"nome\":\"" + escapar(nome_real) + "\"");
}

void apagarTudo(String arg) {
  if (!arg.equalsIgnoreCase("sim")) {
    Serial.println("Isso apaga TODOS os produtos e amostras. Para confirmar digite: w sim");
    return;
  }
  if (!prateleiraVazia()) {
    Serial.println("Esvazie a prateleira e digite t antes de apagar tudo.");
    return;
  }
  total_produtos = 0;
  Serial.println("Catalogo e amostras apagados.");
  enviarEvento("catalogo_apagado", "");
}

void ajustarQuantidade(String arg) {
  int sp = arg.lastIndexOf(' ');
  if (sp < 0) {
    Serial.println("Use: q<nome> <quantidade>, ex: q Cafe 2");
    return;
  }
  String nome = arg.substring(0, sp);
  nome.trim();
  int q = arg.substring(sp + 1).toInt();
  int idx = buscarProduto(nome);
  if (idx < 0 || q < 0) {
    Serial.println("Produto ou quantidade invalida.");
    return;
  }
  produtos[idx].qtd = q;
  Serial.print("Quantidade ajustada: ");
  Serial.print(q);
  Serial.print("x ");
  Serial.println(produtos[idx].nome);
  registrarEvento(produtos[idx].nome, "ajuste manual", 0, totalAtual());
  imprimirPrateleira(totalAtual());
  verificarConsistencia(totalAtual());
}

void tarar() {
  Serial.println("Tarando, mantenha a prateleira vazia...");
  balanca.tare(20);
  limparJanela();
  zero_ref = 0;
  ultimo_total = 0;
  divergente = false;
  total_desconhecidos = 0;
  for (int i = 0; i < total_produtos; i++) produtos[i].qtd = 0;
  ultimaAmostra = millis();
  enviarZero();
  Serial.println("Tara feita. Prateleira vazia. Zero enviado ao banco.");
}

void calibrar(float peso_real) {
  if (peso_real <= 0) {
    Serial.println("Use: c<gramas>, ex: c231");
    return;
  }
  float bruto = balanca.get_value(20);
  float zero_bruto = zero_ref * fator_calibracao;
  fator_calibracao = (bruto - zero_bruto) / peso_real;
  balanca.set_scale(fator_calibracao);
  zero_ref = zero_bruto / fator_calibracao;
  limparJanela();
  ultimo_total = peso_real;
  ultimaAmostra = millis();
  enviarEvento("balanca_calibrada", "\"fator\":" + String(fator_calibracao, 6) + ",\"zero_bruto\":" + String(zeroBrutoAtual()));
  zeroRefSalvo = zero_ref;
  ultimoZeroSalvo = millis();
  Serial.print("Novo fator: ");
  Serial.print(fator_calibracao, 4);
  Serial.println(" (enviado ao banco)");
  Serial.println("Retire o peso e digite t.");
}

String jsonPrateleira() {
  String corpo = "{\"ok\":true";
  corpo += ",\"peso_g\":" + String(totalAtual(), 1);
  corpo += ",\"memoria_g\":" + String(memoriaPrateleira(), 1);
  corpo += ",\"estavel\":" + String(janelaEstavel() ? "true" : "false");
  corpo += ",\"divergente\":" + String(divergente ? "true" : "false");
  corpo += ",\"treinando\":" + String(treinando ? "true" : "false");
  corpo += ",\"itens\":[";

  bool primeiro = true;
  for (int i = 0; i < total_produtos; i++) {
    if (produtos[i].qtd <= 0) continue;
    if (!primeiro) corpo += ",";
    corpo += "{\"produto\":\"" + escapar(produtos[i].nome) + "\"";
    corpo += ",\"qtd\":" + String(produtos[i].qtd);
    corpo += ",\"peso_g\":" + String(produtos[i].media, 1) + "}";
    primeiro = false;
  }
  for (int i = 0; i < total_desconhecidos; i++) {
    if (!primeiro) corpo += ",";
    corpo += "{\"produto\":\"nao identificado\",\"qtd\":1";
    corpo += ",\"peso_g\":" + String(desconhecidos[i], 1) + "}";
    primeiro = false;
  }

  corpo += "]}";
  return corpo;
}

bool autorizado() {
  if (servidor.header("X-Chave") != String(CHAVE)) {
    servidor.send(403, "application/json", "{\"ok\":false,\"erro\":\"chave invalida\"}");
    return false;
  }
  return true;
}

void rotaAbrir() {
  if (!autorizado()) {
    return;
  }

  armarVigiaPorta(0, servidor.arg("sessao").toInt());
  enviarEvento("porta_entrada_liberada", "");
  servidor.send(200, "application/json", "{\"ok\":true,\"porta\":\"entrada\"}");
  Serial.println("[comando] abrir entrada");
}

void rotaLiberarSaida() {
  if (!autorizado()) {
    return;
  }

  armarVigiaPorta(1, servidor.arg("sessao").toInt());
  enviarEvento("porta_saida_liberada", "");
  servidor.send(200, "application/json", "{\"ok\":true,\"porta\":\"saida\"}");
  Serial.println("[comando] liberar saida");
}

bool sensorDizAberta() {
  if (!USAR_SENSOR_PORTA) return false;
  return digitalRead(PINO_SENSOR_PORTA) != PORTA_FECHADA_NIVEL;
}

unsigned long portaAbertaHaMs() {
  return portaAberta ? millis() - portaAbertaDesde : 0;
}

unsigned long tempoVigiado() {
  return vigiando ? millis() - vigiaDesde : 0;
}

void comecarVigia(unsigned long desde) {
  aguardandoAbertura = false;
  vigiando = true;
  vigiaDesde = desde;
  alarmeAvisado = false;
}

const char *nomeLiberacao(int8_t tipo) {
  if (tipo == 0) return "entrada";
  if (tipo == 1) return "saida";
  return "";
}

void avisarPorta(const char *resultado) {
  if (liberacaoTipo < 0) return;
  String tipo = String(nomeLiberacao(liberacaoTipo)) + "_" + resultado;
  Serial.println("[porta] " + tipo + " (sessao " + String(liberacaoSessao) + ")");
  enviarEvento(tipo, "\"sessao_id\":" + String(liberacaoSessao));
  liberacaoTipo = -1;
  liberacaoSessao = 0;
}

void armarVigiaPorta(uint8_t indice, long sessao) {
  if (aguardandoAbertura && liberacaoTipo >= 0 && (liberacaoTipo != (int8_t)indice || liberacaoSessao != sessao)) {
    avisarPorta("expirada");
  }

  liberacaoTipo = indice;
  liberacaoSessao = sessao;

  if (!USAR_SENSOR_PORTA) {
    avisarPorta("confirmada");
    return;
  }

  if (portaAberta) {
    if (!vigiando) comecarVigia(millis());
    Serial.println("[porta] " + String(nomeLiberacao(indice)) + " liberada com a porta ja aberta, vigiando");
    return;
  }

  aguardandoAbertura = true;
  liberadaEm = millis();
  Serial.println("[porta] " + String(nomeLiberacao(indice)) + " liberada, esperando a primeira abertura");
}

uint8_t fasePorta() {
  if (!portaAberta || !vigiando) return FASE_FECHADA;
  unsigned long t = tempoVigiado();
  if (t < PORTA_ESPERA_BUZZER_MS) return FASE_ABERTA;
  if (t < PORTA_ESPERA_BUZZER_MS + PORTA_ESPERA_VOZ_MS) return FASE_BUZZER;
  return FASE_VOZ;
}

unsigned long tempoNaFaseVoz() {
  return tempoVigiado() - (PORTA_ESPERA_BUZZER_MS + PORTA_ESPERA_VOZ_MS);
}

unsigned long vozesDevidas() {
  if (fasePorta() != FASE_VOZ) return 0;
  return tempoNaFaseVoz() / (DURACAO_VOZ_MS + PAUSA_VOZ_MS) + 1;
}

bool vozFalandoAgora() {
  if (fasePorta() != FASE_VOZ) return false;
  return tempoNaFaseVoz() % (DURACAO_VOZ_MS + PAUSA_VOZ_MS) < DURACAO_VOZ_MS;
}

const char *nomeFase(uint8_t fase) {
  if (fase == FASE_ABERTA) return "aberta";
  if (fase == FASE_BUZZER) return "buzzer";
  if (fase == FASE_VOZ) return "voz";
  return "fechada";
}

void ligarBuzzer(bool ligar) {
  if (ligar == buzzerSoando) return;
  buzzerSoando = ligar;
  if (ligar) {
    tone(PINO_BUZZER, BUZZER_FREQUENCIA);
  } else {
    noTone(PINO_BUZZER);
  }
}

void atualizarPorta() {
  bool leitura = sensorDizAberta();

  if (leitura != leituraPortaAnterior) {
    leituraPortaAnterior = leitura;
    mudouLeituraEm = millis();
  }

  if (leitura != portaAberta && millis() - mudouLeituraEm >= ANTIRRUIDO_PORTA_MS) {
    portaAberta = leitura;

    if (portaAberta) {
      portaAbertaDesde = millis();
      bool liberada = aguardandoAbertura;

      if (liberada || ALARME_SEM_LIBERACAO) {
        comecarVigia(portaAbertaDesde);
      }

      Serial.println(liberada ? "[porta] aberta pelo cliente" : "[porta] aberta sem liberacao");
      enviarEvento("porta_aberta", String("\"liberada\":") + (liberada ? "true" : "false"));
    } else {
      unsigned long ficou = millis() - portaAbertaDesde;
      bool eraVigiada = vigiando;
      vigiando = false;
      aguardandoAbertura = false;
      if (eraVigiada) avisarPorta("confirmada");
      Serial.println("[porta] fechada depois de " + String(ficou / 1000.0, 1) + " s");
      enviarEvento("porta_fechada", "\"aberta_s\":" + String(ficou / 1000.0, 1));
    }
  }

  if (aguardandoAbertura && millis() - liberadaEm >= ESPERA_ABERTURA_MS) {
    aguardandoAbertura = false;
    Serial.println("[porta] ninguem abriu a porta liberada, vigia desarmada");
    avisarPorta("expirada");
  }

  uint8_t fase = fasePorta();

  if (fase == FASE_VOZ && !alarmeAvisado) {
    alarmeAvisado = true;
    unsigned long segundos = (PORTA_ESPERA_BUZZER_MS + PORTA_ESPERA_VOZ_MS) / 1000;
    Serial.println("[porta] aberta ha mais de " + String(segundos) + " s, pedindo para fechar por voz");
    enviarEvento("porta_alarme", "\"aberta_s\":" + String(segundos));
  }

  bool querSom = false;
  unsigned long ciclo = BUZZER_LIGADO_MS + BUZZER_DESLIGADO_MS;

  if (fase == FASE_BUZZER || (fase == FASE_VOZ && BUZZER_ENTRE_VOZES && !vozFalandoAgora())) {
    querSom = tempoVigiado() % ciclo < BUZZER_LIGADO_MS;
  }

  if (testeBuzzerAte > 0) {
    if (millis() < testeBuzzerAte) {
      querSom = millis() % ciclo < BUZZER_LIGADO_MS;
    } else {
      testeBuzzerAte = 0;
    }
  }

  ligarBuzzer(querSom);
}

void rotaPortaEstado() {
  String corpo = "{\"ok\":true";
  corpo += ",\"aberta\":" + String(portaAberta ? "true" : "false");
  corpo += ",\"aberta_ms\":" + String(tempoVigiado());
  corpo += ",\"vigiando\":" + String(vigiando ? "true" : "false");
  corpo += ",\"aguardando\":" + String(aguardandoAbertura ? "true" : "false");
  corpo += ",\"liberacao\":\"" + String(nomeLiberacao(liberacaoTipo)) + "\"";
  corpo += ",\"fase\":\"" + String(nomeFase(fasePorta())) + "\"";
  corpo += ",\"voz_n\":" + String(vozesDevidas());
  corpo += ",\"sensor\":" + String(USAR_SENSOR_PORTA ? "true" : "false");
  corpo += "}";

  servidor.sendHeader("Cache-Control", "no-store");
  servidor.send(200, "application/json", corpo);
}

void rotaStatus() {
  if (!autorizado()) {
    return;
  }

  String corpo = "{\"ok\":true";
  corpo += ",\"ip\":\"" + WiFi.localIP().toString() + "\"";
  corpo += ",\"sinal\":" + String(WiFi.RSSI());
  corpo += ",\"ligado_ha_s\":" + String(millis() / 1000);
  corpo += ",\"fila\":" + String(filaUsados);
  corpo += ",\"memoria_livre\":" + String(ESP.getFreeHeap());
  corpo += ",\"hx711\":" + String(hx711_ok ? "true" : "false");
  corpo += ",\"peso_g\":" + String(totalAtual(), 1);
  corpo += ",\"porta_aberta\":" + String(portaAberta ? "true" : "false");
  corpo += ",\"porta_fase\":\"" + String(nomeFase(fasePorta())) + "\"";
  corpo += "}";

  servidor.send(200, "application/json", corpo);
}

void rotaPrateleira() {
  if (!autorizado()) {
    return;
  }
  servidor.send(200, "application/json", jsonPrateleira());
}

void rotaTarar() {
  if (!autorizado()) {
    return;
  }
  tarar();
  enviarSincronizacao();
  servidor.send(200, "application/json", "{\"ok\":true,\"acao\":\"tara\"}");
}

size_t escreverTudo(WiFiClient &cliente, const uint8_t *dados, size_t tamanho) {
  size_t enviado = 0;
  unsigned long ultimoAvanco = millis();

  while (enviado < tamanho) {
    if (!cliente.connected()) break;

    size_t bloco = tamanho - enviado;
    if (bloco > BLOCO_ENVIO) bloco = BLOCO_ENVIO;

    size_t escrito = cliente.write(dados + enviado, bloco);

    if (escrito > 0) {
      enviado += escrito;
      ultimoAvanco = millis();
    } else if (millis() - ultimoAvanco > LIMITE_ENVIO_MS) {
      break;
    } else {
      atualizarPorta();
      delay(2);
    }
  }

  return enviado;
}

void abrirResposta(const char *tipo, const char *cache, size_t total) {
  servidor.sendHeader("Cache-Control", cache);
  servidor.setContentLength(total);
  servidor.send(200, tipo, "");
}

void avisarEnvioIncompleto(const String &caminho, size_t enviado, size_t total) {
  if (enviado >= total) return;
  Serial.println("[web] envio interrompido em " + caminho + ": " + String(enviado) + " de " + String(total) + " bytes");
}

void rotaPagina() {
  const char *html = (const char *)ARQ_HTML;
  const char *alvo = "ENDERECO_SERVIDOR = \"\"";
  const char *achado = strstr(html, alvo);
  WiFiClient cliente = servidor.client();

  if (achado == nullptr) {
    Serial.println("[web] aviso: nao achei ENDERECO_SERVIDOR = \"\" no porta.html");
    abrirResposta("text/html; charset=utf-8", "no-store", ARQ_HTML_TAM);
    avisarEnvioIncompleto("/", escreverTudo(cliente, ARQ_HTML, ARQ_HTML_TAM), ARQ_HTML_TAM);
    return;
  }

  String valor = "ENDERECO_SERVIDOR = \"" + servidorBase + "\"";
  size_t antes = achado - html;
  size_t tamanhoAlvo = strlen(alvo);
  size_t depois = ARQ_HTML_TAM - antes - tamanhoAlvo;
  size_t total = antes + valor.length() + depois;

  abrirResposta("text/html; charset=utf-8", "no-store", total);

  size_t enviado = escreverTudo(cliente, ARQ_HTML, antes);
  if (enviado == antes) {
    enviado += escreverTudo(cliente, (const uint8_t *)valor.c_str(), valor.length());
  }
  if (enviado == antes + valor.length()) {
    enviado += escreverTudo(cliente, ARQ_HTML + antes + tamanhoAlvo, depois);
  }

  avisarEnvioIncompleto("/", enviado, total);
}

void rotaArquivo() {
  String caminho = servidor.uri();

  if (caminho == "/" || caminho == "/index.html" || caminho == "/porta.html") {
    rotaPagina();
    return;
  }

  for (size_t i = 0; i < TOTAL_ARQUIVOS; i++) {
    if (caminho != String(ARQUIVOS[i].caminho)) continue;
    abrirResposta(ARQUIVOS[i].tipo, "max-age=86400", ARQUIVOS[i].tamanho);
    WiFiClient cliente = servidor.client();
    avisarEnvioIncompleto(caminho, escreverTudo(cliente, ARQUIVOS[i].dados, ARQUIVOS[i].tamanho), ARQUIVOS[i].tamanho);
    return;
  }

  servidor.send(404, "application/json", "{\"ok\":false,\"erro\":\"rota inexistente\"}");
}

void definirServidorBase() {
  String base = String(SERVIDOR);
  while (base.length() > 0 && base.endsWith("/")) {
    base.remove(base.length() - 1);
  }
  servidorBase = base;
}

void fixarEndereco() {
  if (!USAR_IP_FIXO) return;

  IPAddress gateway = WiFi.gatewayIP();
  IPAddress mascara = WiFi.subnetMask();

  if (gateway[0] == 0) {
    Serial.println("[wifi] o roteador nao informou o gateway, mantendo o IP dele");
    return;
  }

  IPAddress desejado(gateway[0], gateway[1], gateway[2], ULTIMO_OCTETO);

  if (WiFi.localIP() == desejado) return;

  if (!WiFi.config(desejado, gateway, mascara, gateway)) {
    Serial.println("[wifi] nao consegui fixar o IP, mantendo o do roteador");
    return;
  }

  delay(300);

  if (WiFi.localIP() == desejado) {
    Serial.println("[wifi] IP fixado em " + desejado.toString());
  } else {
    Serial.println("[wifi] o IP fixo nao pegou, seguindo com " + WiFi.localIP().toString());
  }
}

void conectarWifi() {
  WiFi.mode(WIFI_STA);
  WiFi.setSleep(false);
  WiFi.begin(WIFI_NOME, WIFI_SENHA);

  Serial.print("[wifi] conectando");
  unsigned long limite = millis() + 20000;

  while (WiFi.status() != WL_CONNECTED && millis() < limite) {
    delay(400);
    Serial.print(".");
  }

  Serial.println();

  if (WiFi.status() != WL_CONNECTED) {
    Serial.println("[wifi] sem conexao, tentando de novo no loop");
    return;
  }

  Serial.println("[wifi] o roteador deu " + WiFi.localIP().toString());
  fixarEndereco();


}

void imprimirEnderecos() {
  String ip = WiFi.localIP().toString();
  Serial.println();
  Serial.println("=============== REDE INICIADO MY FRIEND ===============");
  Serial.println("Painel da porta: http://" + ip + "/");
  Serial.println("API do PHP:      " + servidorBase);
  Serial.println("====================================");
  Serial.println();
}

void testarServidor() {
  Serial.println("Testando " + servidorBase + " ...");

  if (WiFi.status() != WL_CONNECTED) {
    Serial.println("  Sem Wi-Fi.");
    return;
  }

  HTTPClient http;
  String destino = servidorBase + "/api/rota.php?acao=balanca";

  if (!http.begin(destino)) {
    Serial.println("  Endereco invalido: " + destino);
    return;
  }

  http.setConnectTimeout(TEMPO_LIMITE_HTTP);
  http.setTimeout(TEMPO_LIMITE_HTTP);
  http.addHeader("X-Chave", CHAVE);
  int codigo = http.GET();
  String corpo = http.getString();
  http.end();

  if (codigo < 0) {
    Serial.println("  Nao alcancou o servidor. Confira o IP do PC, se o PHP esta rodando e o firewall.");
    return;
  }

  Serial.println("  HTTP " + String(codigo) + " de " + destino);

  if (codigo == 200 && corpo.startsWith("marketauto-balanca")) {
    int produtosNoBanco = 0;
    int pos = corpo.indexOf("\nproduto=");
    while (pos >= 0) {
      produtosNoBanco++;
      pos = corpo.indexOf("\nproduto=", pos + 1);
    }
    Serial.println("  API, chave e banco OK. " + String(produtosNoBanco) + " produto(s) da balanca no banco.");
    return;
  }

  if (codigo >= 300 && codigo < 400) {
    Serial.println("  Chegou no servidor, mas ele redirecionou em vez de responder a API.");
    Serial.println("  " + String(DICA_RAIZ));
  } else if (codigo == 403) {
    Serial.println("  A API recusou a chave. A CHAVE do .ino precisa ser igual a ESP32_CHAVE do config.php.");
  } else if (codigo == 404) {
    Serial.println("  Chegou no servidor, mas o caminho esta errado.");
  } else if (codigo >= 500) {
    Serial.println("  A API respondeu com erro interno. Confira se o PostgreSQL esta ligado.");
  }

  Serial.println("  Resposta: " + corpo.substring(0, 160));
}

void cuidarDoWifi() {
  if (millis() < proximaChecagemWifi) {
    return;
  }

  proximaChecagemWifi = millis() + INTERVALO_WIFI_MS;

  if (WiFi.status() != WL_CONNECTED) {
    Serial.println("[wifi] caiu, reconectando");
    WiFi.disconnect();
    WiFi.reconnect();
  }
}

void ajuda() {
  Serial.println();
  Serial.println("Comandos:");
  Serial.println("  t               tarar (prateleira vazia, zera a memoria)");
  Serial.println("  p               mostrar prateleira e conferir memoria");
  Serial.println("  l               catalogo de produtos");
  Serial.println("  e               eventos");
  Serial.println("  z               apagar eventos");
  Serial.println("  m<nome>=<preco>=<qtd>  treinar, cadastrar e abastecer (ex: m Cafe = 8,90 = 10)");
  Serial.println("  u               desfazer ultima amostra (durante o treino)");
  Serial.println("  s               terminar treino / parar monitor");
  Serial.println("  r<nome>         remover produto e suas amostras");
  Serial.println("  w sim           apagar todos os produtos e amostras");
  Serial.println("  q<nome> <qtd>   corrigir quantidade (ex: q Cafe 2)");
  Serial.println("  x               limpar objetos nao identificados");
  Serial.println("  a               analise de produtos confundiveis");
  Serial.println("  v               liga/desliga leitura continua");
  Serial.println("  d               liga/desliga monitor de deriva");
  Serial.println("  i               informacoes de rede e do servidor web");
  Serial.println("  n               testar a conexao com a API do PHP");
  Serial.println("  1               pulsar a trava da entrada"); // Liberação lógica, fiz só para fins de demonstração
  Serial.println("  2               pulsar a trava da saida");// Liberação lógica, fiz só para fins de demonstração
  Serial.println("  3               testar o buzzer por 2 segundos");
  Serial.println("  c<gramas>       coloque o produto com peso conhecido em cima, que o fator de calibracao vai ser atualizado e terá maior precisao na hora da leitura (ex: c231)");
  Serial.println("  h               ajuda");
  Serial.println();
}

void listarCatalogo() {
  Serial.println();
  if (total_produtos == 0) {
    Serial.println("Catalogo vazio. Cadastre produtos com m<nome>.");
    Serial.println();
    return;
  }
  Serial.println("nome,media_g,desvio_g,margem_g,amostras,qtd,entradas,saidas,voltas");
  for (int i = 0; i < total_produtos; i++) {
    Produto &p = produtos[i];
    Serial.print(p.nome);
    Serial.print(",");
    Serial.print(p.media, 1);
    Serial.print(",");
    Serial.print(desvioAmostral(p), 2);
    Serial.print(",");
    Serial.print(Z_ACEITA * sigmaProduto(p), 1);
    Serial.print(",");
    Serial.print(p.n);
    Serial.print(",");
    Serial.print(p.qtd);
    Serial.print(",");
    Serial.print(p.entradas);
    Serial.print(",");
    Serial.print(p.saidas);
    Serial.print(",");
    Serial.println(p.voltas);
  }
  Serial.println();
}

void listarEventos() {
  Serial.println();
  Serial.println("tempo_s,descricao,evento,delta_g,lido_g,memoria_g");
  for (int i = 0; i < total_eventos; i++) {
    Serial.print(eventos[i].tempo_s);
    Serial.print(",");
    Serial.print(eventos[i].descricao);
    Serial.print(",");
    Serial.print(eventos[i].tipo);
    Serial.print(",");
    Serial.print(eventos[i].delta, 1);
    Serial.print(",");
    Serial.print(eventos[i].lido, 1);
    Serial.print(",");
    Serial.println(eventos[i].memoria, 1);
  }
  Serial.print("Total: ");
  Serial.println(total_eventos);
  Serial.println();
}

void informarRede() {
  Serial.println();
  Serial.print("Wi-Fi: ");
  Serial.println(WiFi.status() == WL_CONNECTED ? "conectado" : "desconectado");
  Serial.println("IP: " + WiFi.localIP().toString());
  Serial.print("Sinal: ");
  Serial.print(WiFi.RSSI());
  Serial.println(" dBm");
  Serial.println("Painel da porta: http://" + WiFi.localIP().toString() + "/");
  Serial.println("API do PHP: " + servidorBase);
  Serial.print("Porta: ");
  if (!USAR_SENSOR_PORTA) {
    Serial.println("sensor desativado no codigo");
  } else {
    Serial.print(portaAberta ? "aberta" : "fechada");
    if (portaAberta) {
      Serial.print(" ha ");
      Serial.print(portaAbertaHaMs() / 1000);
      Serial.print(" s");
    }
    if (vigiando) {
      Serial.print(", vigiando (fase ");
      Serial.print(nomeFase(fasePorta()));
      Serial.print(")");
    } else if (aguardandoAbertura) {
      Serial.print(", ");
      Serial.print(nomeLiberacao(liberacaoTipo));
      Serial.print(" liberada esperando o cliente abrir");
    }
    Serial.println();
  }
  Serial.print("Eventos na fila: ");
  Serial.println(filaUsados);
  Serial.print("Pagina: embutida no firmware, ");
  Serial.print(TOTAL_ARQUIVOS);
  Serial.println(" arquivos");
  Serial.print("Catalogo da API: ");
  Serial.println(catalogo_pronto ? "carregado" : "aguardando");
  Serial.print("Memoria livre: ");
  Serial.print(ESP.getFreeHeap());
  Serial.println(" bytes");
  Serial.println();
}

void processarComando() {
  if (!Serial.available()) return;

  String cmd = Serial.readStringUntil('\n');
  cmd.trim();
  if (cmd.length() == 0) return;

  char c = cmd.charAt(0);
  String arg = cmd.substring(1);
  arg.trim();

  if (treinando && c != 's' && c != 'u' && c != 'v' && c != 'h' && c != 'i' && c != 'n') {
    Serial.println("Em treino. Use u para desfazer ou s para terminar.");
    return;
  }

  if (abastecendo && c != 's' && c != 'h' && c != 'i' && c != 'n' && c != 'p' && c != 'v') {
    Serial.println("Abastecendo. Coloque as unidades na prateleira ou s para terminar.");
    return;
  }

  if (!catalogo_pronto && c != 'i' && c != 'n' && c != 'h' && c != '1' && c != '2' && c != '3') {
    Serial.println("Aguardando o catalogo da API. Use n para testar a conexao.");
    return;
  }

  if (c == 't') {
    tarar();
    enviarSincronizacao();
  } else if (c == 'p') {
    imprimirPrateleira(totalAtual());
    verificarConsistencia(totalAtual());
  } else if (c == 'l') {
    listarCatalogo();
  } else if (c == 'f') {
    Serial.println("As amostras agora ficam no banco, na tabela amostras.");
  } else if (c == 'e') {
    listarEventos();
  } else if (c == 'z') {
    total_eventos = 0;
    Serial.println("Eventos apagados.");
  } else if (c == 'm') {
    iniciarTreino(arg);
  } else if (c == 'u') {
    if (treinando) {
      desfazerAmostra();
    } else {
      Serial.println("u so funciona durante o treino.");
    }
  } else if (c == 's') {
    if (treinando) {
      encerrarTreino();
    } else if (abastecendo) {
      encerrarAbastecimento();
    } else {
      monitor_deriva = false;
      Serial.println("Parado.");
    }
  } else if (c == 'r') {
    removerProduto(arg);
  } else if (c == 'w') {
    apagarTudo(arg);
  } else if (c == 'q') {
    ajustarQuantidade(arg);
  } else if (c == 'x') {
    total_desconhecidos = 0;
    Serial.println("Nao identificados apagados da memoria.");
    enviarSincronizacao();
  } else if (c == 'a') {
    analisarConfusao();
  } else if (c == 'v') {
    imprimir_continuo = !imprimir_continuo;
    Serial.println(imprimir_continuo ? "Leitura continua ligada." : "Leitura continua desligada.");
  } else if (c == 'd') {
    monitor_deriva = !monitor_deriva;
    inicio_deriva = millis();
    Serial.println(monitor_deriva ? "tempo_s,leitura_g" : "Monitor de deriva desligado.");
  } else if (c == 'c') {
    calibrar(arg.toFloat());
  } else if (c == 'i') {
    informarRede();
  } else if (c == 'n') {
    testarServidor();
  } else if (c == '1') {
    armarVigiaPorta(0, 0);
  } else if (c == '2') {
    armarVigiaPorta(1, 0);
  } else if (c == '3') {
    testeBuzzerAte = millis() + TESTE_BUZZER_MS;
    Serial.println("Buzzer tocando por 2 segundos.");
  } else if (c == 'h') {
    ajuda();
  } else {
    Serial.println("Comando desconhecido. Digite h.");
  }
}

bool carregarDaApi() {
  if (WiFi.status() != WL_CONNECTED) {
    Serial.println("[api] sem Wi-Fi, aguardando para carregar o catalogo");
    return false;
  }

  HTTPClient http;
  String destino = servidorBase + "/api/rota.php?acao=balanca";

  if (!http.begin(destino)) {
    return false;
  }

  http.setConnectTimeout(TEMPO_LIMITE_HTTP);
  http.setTimeout(TEMPO_LIMITE_HTTP);
  http.addHeader("X-Chave", CHAVE);

  int codigo = http.GET();
  String corpo = http.getString();
  http.end();

  if (codigo != 200 || !corpo.startsWith("marketauto-balanca") || corpo.indexOf("\nfim") < 0) {
    Serial.println("[api] nao consegui carregar o catalogo (" + String(codigo) + "), tentando de novo");
    if (codigo >= 300 && codigo < 400) Serial.println("[api] " + String(DICA_RAIZ));
    return false;
  }

  float fator = 0;
  bool temZero = false;
  long zero = 0;
  total_produtos = 0;
  total_desconhecidos = 0;

  unsigned int pos = 0;
  while (pos < corpo.length()) {
    int fim = corpo.indexOf('\n', pos);
    if (fim < 0) fim = corpo.length();
    String linha = corpo.substring(pos, fim);
    pos = fim + 1;
    linha.replace("\r", "");

    int igual = linha.indexOf('=');
    if (igual < 0) continue;
    String chave = linha.substring(0, igual);
    String valor = linha.substring(igual + 1);

    if (chave == "fator") {
      fator = valor.toFloat();
    } else if (chave == "zero") {
      zero = valor.toInt();
      temZero = true;
    } else if (chave == "desconhecido" && total_desconhecidos < MAX_DESCONHECIDOS) {
      desconhecidos[total_desconhecidos++] = valor.toFloat();
    } else if (chave == "produto" && total_produtos < MAX_PRODUTOS) {
      int t1 = valor.indexOf('\t');
      int t2 = valor.indexOf('\t', t1 + 1);
      int t3 = valor.indexOf('\t', t2 + 1);
      int t4 = valor.indexOf('\t', t3 + 1);
      if (t1 < 0 || t2 < 0 || t3 < 0 || t4 < 0) continue;
      int qtd = valor.substring(0, t1).toInt();
      int n = valor.substring(t1 + 1, t2).toInt();
      float media = valor.substring(t2 + 1, t3).toFloat();
      float desvio = valor.substring(t3 + 1, t4).toFloat();
      float m2 = n > 1 ? desvio * desvio * (n - 1) : 0;
      produtos[total_produtos++] = Produto{ valor.substring(t4 + 1), media, m2, n, qtd, 0, 0, 0 };
    }
  }

  if (fator != 0) {
    fator_calibracao = fator;
  } else {
    Serial.println("[api] banco sem calibracao, usando o fator padrao. Calibre com c<gramas>.");
  }
  balanca.set_scale(fator_calibracao);

  Serial.print("[api] catalogo carregado: ");
  Serial.print(total_produtos);
  Serial.print(" produto(s), ");
  Serial.print(total_desconhecidos);
  Serial.println(" nao identificado(s)");

  if (temZero) {
    balanca.set_offset(zero);
    zero_ref = 0;
    zeroRefSalvo = 0;
    ultimoZeroSalvo = millis();
    limparJanela();
    divergente = false;
    ultimo_total = memoriaPrateleira();
    ultimaAmostra = millis();
    Serial.print("Retomando de onde parou: zero restaurado, memoria com ");
    Serial.print(memoriaPrateleira(), 1);
    Serial.println(" g na prateleira.");
  } else {
    Serial.println("Primeiro uso: o banco nao tem zero salvo. Tarando com a prateleira vazia.");
    tarar();
    enviarSincronizacao();
  }

  return true;
}

void tentarCarregarCatalogo() {
  if (catalogo_pronto || millis() < proximaCargaCatalogo) return;
  proximaCargaCatalogo = millis() + ESPERA_CATALOGO_MS;

  if (!carregarDaApi()) return;

  catalogo_pronto = true;
  listarCatalogo();
  if (total_produtos > 1) analisarConfusao();
  imprimirPrateleira(memoriaPrateleira());
  Serial.println("Pronto.");
}

void lerBalanca() {
  if (!catalogo_pronto) return;

  if (!balanca.is_ready()) {
    if (hx711_ok && millis() - ultimaAmostra > ESPERA_HX711_MS) {
      Serial.println("Erro: HX711 nao responde. Confira DT, SCK, VCC e GND.");
      hx711_ok = false;
    }
    return;
  }

  if (!hx711_ok) {
    Serial.println("HX711 voltou a responder.");
    hx711_ok = true;
  }
  ultimaAmostra = millis();

  acumulador += balanca.get_units(1);
  parcial++;
  if (parcial < 2) return;

  adicionarLeitura(acumulador / 2.0);
  acumulador = 0;
  parcial = 0;

  if (!janelaEstavel()) return;

  float total = totalAtual();
  float delta = total - ultimo_total;

  if (fabs(delta) >= LIMITE_MUDANCA) processarMudanca(delta, total);

  if (!treinando && prateleiraVazia() && fabs(total) < LIMITE_MUDANCA) {
    zero_ref = mediaJanela();
    total = 0;
    if (fabs(zero_ref - zeroRefSalvo) >= LIMITE_ZERO_SALVAR && millis() - ultimoZeroSalvo >= INTERVALO_ZERO_MS) {
      enviarZero();
    }
  }

  ultimo_total = total;
}

void imprimirPeriodico() {
  if (monitor_deriva && millis() - ultimo_print >= 1000) {
    Serial.print((millis() - inicio_deriva) / 1000);
    Serial.print(",");
    Serial.println(totalAtual(), 2);
    ultimo_print = millis();
  } else if (imprimir_continuo && !monitor_deriva && millis() - ultimo_print >= 400) {
    Serial.print("Peso atual: ");
    Serial.print(totalAtual(), 1);
    Serial.println(" g");
    ultimo_print = millis();
  }
}

void setup() {
  Serial.begin(115200);
  Serial.setTimeout(100);
  delay(500);

  prefixoEventos = String((unsigned long)esp_random(), HEX);

  pinMode(PINO_SENSOR_PORTA, INPUT_PULLUP);
  pinMode(PINO_BUZZER, OUTPUT);
  digitalWrite(PINO_BUZZER, LOW);

  definirServidorBase();

  conectarWifi();

  servidor.collectHeaders(CABECALHOS_LIDOS, 1);
  servidor.on("/abrir", HTTP_GET, rotaAbrir);
  servidor.on("/liberar-saida", HTTP_GET, rotaLiberarSaida);
  servidor.on("/status", HTTP_GET, rotaStatus);
  servidor.on("/prateleira", HTTP_GET, rotaPrateleira);
  servidor.on("/tarar", HTTP_GET, rotaTarar);
  servidor.on("/porta-estado", HTTP_GET, rotaPortaEstado);
  servidor.on("/", HTTP_GET, rotaPagina);
  servidor.onNotFound(rotaArquivo);
  servidor.begin();

  Serial.println("[servidor] no ar na porta 80");

  balanca.begin(PINO_DT, PINO_SCK);

  Serial.println("Aguardando estabilizar...");
  delay(3000);

  balanca.set_scale(fator_calibracao);
  ultimaAmostra = millis();
  ajuda();

  imprimirEnderecos();
  enviarEvento("esp32_ligou", "\"ip\":\"" + WiFi.localIP().toString() + "\"");
  Serial.println("Buscando catalogo, calibracao e zero na API...");
}

void loop() {
  servidor.handleClient();
  processarComando();
  atualizarPorta();
  cuidarDoWifi();
  processarFila();
  tentarCarregarCatalogo();
  lerBalanca();
  imprimirPeriodico();
}
