# simulator/

Script em PHP que gera leituras das torres T02 a T06 e as envia para a API, como se fossem dispositivos reais. Também obedece aos comandos remotos (ligar, desligar e dimerizar).

## Uso

Dentro da pasta do projeto:

```
php simulator/simulador.php
```

Opções:

- `--url=ENDERECO`: endereço de `api/leituras.php` (padrão `http://localhost/mineralux/api/leituras.php`)
- `--intervalo=SEGUNDOS`: tempo entre envios (padrão 5)
- `--ciclos=N`: número de envios (padrão: sem limite)
- `--cenario=neblina|bateria|sensor|queda`: situações de demonstração

Os tokens em `torres.php` devem ser iguais aos do banco. As torres simuladas aparecem com origem "simulada".
