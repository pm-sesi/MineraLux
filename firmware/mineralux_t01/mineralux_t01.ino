// MineraLux - firmware da torre T01 (protótipo ESP32 DevKit V1)
//
// Lê temperatura/umidade (DHT22) e luminosidade (LDR), envia para a API por HTTP POST
// a cada 5 s e obedece ao comando remoto recebido na resposta (ligar, desligar, dimerizar),
// acionando o LED da placa (GPIO2) com PWM.
//
// Bateria, consumo e fonte de alimentação são SIMULADOS aqui (o protótipo não os mede).
//
// Bibliotecas (Gerenciador de Bibliotecas da Arduino IDE):
//   - "DHT sensor library" (Adafruit)  + "Adafruit Unified Sensor"
// Placa: "ESP32 Dev Module" (pacote esp32 da Espressif, versão 2.x ou 3.x).
//
// Antes de gravar: copie secrets.example.h para secrets.h (na mesma pasta) e preencha.

#include <WiFi.h>
#include <HTTPClient.h>
#include <DHT.h>
#include "secrets.h"

// ---- Pinos (conforme o esquema de ligação) ----
const int PINO_DHT = 4;      // DATA do DHT22
const int PINO_LDR = 34;     // divisor de tensão do LDR (ADC1, só entrada)
const int PINO_LED = 2;      // LED da própria placa

// Se a luminosidade subir quando escurece, troque para true (depende de como o divisor foi montado).
const bool LDR_INVERTIDO = false;

const unsigned long INTERVALO_MS = 5000;
const unsigned long TIMEOUT_HTTP_MS = 4000;

DHT dht(PINO_DHT, DHT22);

bool ledLigado = true;
int brilho = 100;            // 0 a 100
float bateriaSim = 80.0;     // simulada
unsigned long ultimoEnvio = 0;

// ---------- LED com PWM (compatível com esp32 core 2.x e 3.x) ----------
void iniciarLed() {
#if defined(ESP_ARDUINO_VERSION_MAJOR) && ESP_ARDUINO_VERSION_MAJOR >= 3
  ledcAttach(PINO_LED, 5000, 8);
#else
  ledcSetup(0, 5000, 8);
  ledcAttachPin(PINO_LED, 0);
#endif
}

void escreverLed(int duty) {
#if defined(ESP_ARDUINO_VERSION_MAJOR) && ESP_ARDUINO_VERSION_MAJOR >= 3
  ledcWrite(PINO_LED, duty);
#else
  ledcWrite(0, duty);
#endif
}

void atualizarLed() {
  escreverLed(ledLigado ? (brilho * 255) / 100 : 0);
}

// ---------- Wi-Fi ----------
void conectarWifi() {
  if (WiFi.status() == WL_CONNECTED) return;
  Serial.print("Conectando ao Wi-Fi");
  WiFi.mode(WIFI_STA);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);
  unsigned long inicio = millis();
  while (WiFi.status() != WL_CONNECTED && millis() - inicio < 15000) {
    delay(500);
    Serial.print(".");
  }
  if (WiFi.status() == WL_CONNECTED) {
    Serial.print(" ok, IP ");
    Serial.println(WiFi.localIP());
  } else {
    Serial.println(" falhou (tentará de novo)");
  }
}

// ---------- Leitura dos sensores ----------
float lerLuminosidade() {
  // média de 8 amostras para reduzir o ruído do ADC
  long soma = 0;
  for (int i = 0; i < 8; i++) soma += analogRead(PINO_LDR);
  float pct = (soma / 8.0f) / 4095.0f * 100.0f;
  if (LDR_INVERTIDO) pct = 100.0f - pct;
  return pct;
}

// Acrescenta "campo":valor ao JSON, ou null se o valor for inválido (sensor com defeito).
void campo(String &json, const char *nome, float valor, int casas) {
  json += "\"";
  json += nome;
  json += "\":";
  json += isnan(valor) ? String("null") : String(valor, casas);
  json += ",";
}

// ---------- Comando remoto ----------
// Procura em "resp" algo como: "comando":{"acao":"dimerizar","valor":40}
void tratarComando(const String &resp) {
  int i = resp.indexOf("\"comando\":{");
  if (i < 0) return;  // "comando":null
  if (resp.indexOf("\"acao\":\"ligar\"", i) > 0) {
    ledLigado = true;
    brilho = 100;
    Serial.println("Comando: ligar");
  } else if (resp.indexOf("\"acao\":\"desligar\"", i) > 0) {
    ledLigado = false;
    Serial.println("Comando: desligar");
  } else if (resp.indexOf("\"acao\":\"dimerizar\"", i) > 0) {
    int v = resp.indexOf("\"valor\":", i);
    if (v > 0) {
      brilho = constrain(resp.substring(v + 8).toInt(), 0, 100);
      ledLigado = brilho > 0;
      Serial.print("Comando: dimerizar ");
      Serial.println(brilho);
    }
  }
  atualizarLed();
}

// ---------- Envio ----------
void enviarLeitura() {
  float temperatura = dht.readTemperature();
  float umidade = dht.readHumidity();
  float luminosidade = lerLuminosidade();

  // Valores simulados
  float consumo = ledLigado ? 12.0f * brilho / 100.0f : 0.5f;
  bateriaSim += (random(-5, 6) / 100.0f);  // oscila de leve
  bateriaSim = constrain(bateriaSim, 5.0f, 100.0f);

  String json = "{\"device_id\":\"" DEVICE_ID "\",\"token\":\"" DEVICE_TOKEN "\",";
  campo(json, "temperatura", temperatura, 1);
  campo(json, "umidade", umidade, 1);
  campo(json, "luminosidade", luminosidade, 1);
  campo(json, "bateria", bateriaSim, 1);
  campo(json, "consumo_w", consumo, 1);
  json += "\"alimentacao\":\"solar\"}";

  HTTPClient http;
  http.setTimeout(TIMEOUT_HTTP_MS);
  http.begin(String(SERVER_URL) + "/leituras.php");
  http.addHeader("Content-Type", "application/json");
  int codigo = http.POST(json);

  Serial.print(isnan(temperatura) ? "DHT22 falhou" : String(temperatura, 1) + " C");
  Serial.print(" | luz ");
  Serial.print(luminosidade, 0);
  Serial.print("% | HTTP ");
  Serial.println(codigo);

  if (codigo == 201) {
    tratarComando(http.getString());
  } else if (codigo == 401) {
    Serial.println("Token ou device_id recusados: confira o secrets.h e o cadastro no banco.");
  }
  http.end();
}

void setup() {
  Serial.begin(115200);
  delay(300);
  Serial.println("\nMineraLux " DEVICE_ID " iniciando");
  analogReadResolution(12);
  iniciarLed();
  atualizarLed();
  dht.begin();
  conectarWifi();
}

void loop() {
  if (WiFi.status() != WL_CONNECTED) {
    conectarWifi();
  }
  if (WiFi.status() == WL_CONNECTED && millis() - ultimoEnvio >= INTERVALO_MS) {
    ultimoEnvio = millis();
    enviarLeitura();
  }
  delay(50);
}
