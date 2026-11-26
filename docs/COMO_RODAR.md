# Como rodar o MineraLux (WAMP ou XAMPP)

1. Copie a pasta `mineralux` para `htdocs` (XAMPP) ou `www` (WAMP). Requer PHP 8.1 ou superior.
2. No phpMyAdmin, aba **Importar**: envie `database/schema.sql` e depois `database/seed.sql`.
3. Copie `api/config.example.php` para `api/config.php` (no XAMPP/WAMP o padrão `root` sem senha já funciona).
4. Abra `http://localhost/mineralux/public/`.
   - Operador: `operador` / `operador123`
   - Manutenção: `manutencao` / `manutencao123`
5. Para ver as torres simuladas (T02 a T06), abra o terminal na pasta do projeto e rode:
   `php simulator/simulador.php`
   Cenários para a banca: `--cenario=neblina`, `bateria`, `sensor` ou `queda`.
6. A torre T01 é a do protótipo ESP32: ela envia leituras para `api/leituras.php` com o token cadastrado no banco.

## Antes da banca
- Troque as senhas de demonstração e os tokens do `seed.sql`.
- Os limites dos alertas estão em `api/lib/regras_alertas.php` e devem ser validados com o orientador.
- Luminosidade é um valor relativo (0 a 100 %); bateria, consumo e fonte de alimentação são simulados.
