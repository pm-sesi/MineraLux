# firmware/

Código do protótipo ESP32 (torre **T01**).

## O que o código faz

- Lê temperatura e umidade (DHT22) e luminosidade relativa (LDR), e envia em JSON para a API a cada 5 s.
- Bateria, consumo e fonte de alimentação são **simulados** no firmware.
- Lê o comando pendente na resposta do envio e aciona o LED da placa (ligar, desligar e dimerizar por PWM).
- Reconecta ao Wi-Fi sozinho se a rede cair.

## Como gravar

1. Arduino IDE com o pacote **esp32** (Espressif) e as bibliotecas **DHT sensor library** e **Adafruit Unified Sensor**.
2. Copie `mineralux_t01/secrets.example.h` para `mineralux_t01/secrets.h` e preencha: Wi-Fi, endereço do servidor e token.
   - `SERVER_URL` usa o **IP do computador** que roda o XAMPP/WAMP (ex.: `http://192.168.0.10/mineralux/api`), não `localhost`.
   - O token deve ser o mesmo da luminária T01 no banco (`seed.sql`).
3. Abra `mineralux_t01/mineralux_t01.ino`, escolha a placa **ESP32 Dev Module**, a porta COM e envie.
4. Abra o Monitor Serial a 115200 para acompanhar. HTTP 201 significa leitura aceita.

## Pinos

| Função | GPIO |
|---|---|
| DHT22 (DATA) | 4 |
| LDR (divisor de tensão) | 34 |
| LED da placa | 2 |

Se a luminosidade subir quando escurece, troque `LDR_INVERTIDO` para `true`.
