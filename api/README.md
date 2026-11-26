# api/

Back-end em PHP: recebe as leituras do ESP32 e do simulador, valida o token do dispositivo, grava no MySQL, gera alertas e entrega comandos às placas.

## Configuração

1. Copie `config.example.php` para `config.php`.
2. Ajuste as credenciais do banco (no WAMP/XAMPP, `root` sem senha).
3. Não envie o `config.php` ao GitHub (já está no `.gitignore`).

## Endpoints

| Endpoint | Método | Quem usa | Função |
| --- | --- | --- | --- |
| `auth.php` | GET / POST | Navegador | Consulta o usuário logado, login e logout |
| `leituras.php` | POST | ESP32 e simulador | Recebe uma leitura (token por dispositivo) e devolve o comando pendente |
| `luminarias.php` | GET / POST | Navegador | Lista as torres com estado e alertas; mover e cadastrar (operador) |
| `alertas.php` | GET / POST | Navegador | Lista alertas; marcar como em tratamento (manutenção) |
| `historico.php` | GET | Navegador | Leituras de uma torre por período (1h, 6h, 24h, 7d) |
| `comandos.php` | POST | Navegador | Cria comando remoto (operador) |

As regras e os limites dos alertas ficam em `lib/regras_alertas.php`.
