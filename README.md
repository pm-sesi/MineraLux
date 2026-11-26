# MineraLux – Monitoramento Inteligente de Iluminação em Mineração

Plataforma web para monitorar, de forma remota, torres de iluminação móveis e autônomas em minas a céu aberto. O sistema mostra o estado de cada torre (bateria, temperatura, luminosidade, consumo e falhas), gera alertas, guarda o histórico e exibe a localização das torres em um mapa 2D interativo.

Um protótipo com **ESP32** e sensores fornece dados reais (torre T01). As demais torres são **simuladas por software** para demonstrar o funcionamento em escala.

> **Status:** em desenvolvimento. Projeto acadêmico (TCC). O site, a API e o simulador estão funcionando; o firmware do ESP32 está escrito e aguarda testes na placa.

## Contexto

- **Desafio:** Startup Challenge SAGA SENAI de Inovação 2026.
- **Demanda:** "Soluções Inteligentes em Iluminação", da Mineração Morro do Ipê S.A. (MG).
- **Problema:** as vias da mina mudam com frequência, há trechos remotos e baixa visibilidade (como serração), e as luminárias convencionais falham, consomem muito e exigem manutenção constante.
- **Nossa proposta:** uma camada de monitoramento e controle que avisa antes de a falha comprometer a via e mostra onde cada torre está.
- **Escola:** SESI/SENAI Horto, curso técnico de Informática para a Internet.

## Funcionalidades

- [x] Recepção das leituras do ESP32 e do simulador por HTTP (JSON), com token por dispositivo
- [x] Dashboard de status das luminárias, atualizado a cada 5 s
- [x] Alertas automáticos (bateria baixa, temperatura alta, baixa visibilidade, falha de sensor, sem comunicação), com ciclo aberto → em tratamento → resolvido
- [x] Mapa 2D interativo da mina, com cor por estado e posição editável das torres
- [x] Histórico e gráficos por luminária e período
- [x] Acionamento remoto básico (ligar, desligar e dimerizar)
- [x] Login com perfis de operador e manutenção
- [x] Simulador em PHP das demais torres, com cenários de demonstração
- [x] Firmware do ESP32 (escrito, ainda não testado na placa)
- [ ] Relatório com exportação CSV
- [ ] Trajeto das torres no mapa

**Sobre os dados do protótipo:**
- Temperatura e umidade vêm do DHT22 e a luminosidade vem de um LDR.
- A luminosidade é um valor **relativo (0 a 100 %)**, sem calibração em lux.
- **Bateria, consumo e fonte de alimentação são simulados.** O protótipo não mede esses valores.
- A baixa visibilidade é **estimada** a partir de umidade e luminosidade. Não é uma medição direta de neblina.

## Arquitetura

```
ESP32 (dados reais) ──┐
                      ├─ HTTP/JSON ─▶ API em PHP ─▶ MySQL
Simulador em PHP ─────┘                   ▲
                                          │ consulta a cada 5 s
                              Interface web (HTML, CSS e JavaScript)
```

## Tecnologias

| Camada | Tecnologia |
| --- | --- |
| Front-end | HTML, CSS e JavaScript (sem bibliotecas externas) |
| Back-end | PHP 8.1 ou superior (PDO) |
| Banco de dados | MySQL |
| Protótipo físico | ESP32 DevKit V1, sensor DHT22 (temperatura e umidade), LDR (luminosidade) e LED da placa |

## Estrutura de pastas

```
.
├── api/          # endpoints PHP (login, leituras, luminárias, alertas, histórico, comandos)
├── public/       # interface web (login, painel, alertas, histórico, luminárias)
├── database/     # schema.sql (tabelas) e seed.sql (dados de demonstração)
├── firmware/     # código do ESP32 (Arduino IDE)
├── simulator/    # script PHP que simula as demais torres
└── docs/         # documentação (veja docs/COMO_RODAR.md)
```

## Como executar (ambiente local)

Requisitos: WAMP ou XAMPP (PHP 8.1+ e MySQL). Para o protótipo, uma placa ESP32 na mesma rede Wi-Fi do computador.

1. Clone o repositório dentro da pasta do servidor web: `www` no WAMP ou `htdocs` no XAMPP.
2. Inicie o Apache e o MySQL.
3. No phpMyAdmin, importe `database/schema.sql` e depois `database/seed.sql`.
4. Copie `api/config.example.php` para `api/config.php` (o `config.php` não vai para o GitHub).
5. Acesse `http://localhost/mineralux/public/` e entre com um dos usuários de demonstração do `seed.sql`.
6. Para ver as torres simuladas, rode no terminal, dentro da pasta do projeto: `php simulator/simulador.php`

Passo a passo completo, com os cenários de teste: [docs/COMO_RODAR.md](docs/COMO_RODAR.md).

> As senhas e os tokens do `seed.sql` são **apenas para desenvolvimento**. Troque-os antes de qualquer uso real.

## Exemplo de envio de leitura

`POST api/leituras.php`

```json
{
  "device_id": "T01",
  "token": "...",
  "bateria": 78,
  "temperatura": 31.5,
  "umidade": 62,
  "luminosidade": 75,
  "consumo_w": 9.8,
  "alimentacao": "solar"
}
```

A resposta traz os alertas novos e o comando remoto pendente da torre (ou `null`).

## Cronograma

Calendário sugerido pelo instrutor (não definitivo):

| Data | Marco |
| --- | --- |
| 27/11 | Planejamento técnico |
| 02/12 | MVP e demonstração intermediária |
| 04/12 | Validação |
| 08/12 | Documentação e vídeo pitch |
| 10/12 | Banca final |

## Equipe

- Jonathan Santos Blard
- Pedro Maia Fontes Lage

## Aviso

Projeto acadêmico, sem fins comerciais. Os dados de torres, luminárias e da mina usados nas demonstrações são simulados ou de protótipo. Licença a definir.
