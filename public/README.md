# public/

Interface web (HTML, CSS e JavaScript, sem bibliotecas externas).

## Telas

- `index.html`: login (perfis de operador e manutenção)
- `painel.html`: resumo, mapa 2D interativo, detalhe da torre, comando remoto e alertas ativos
- `alertas.html`: alertas ativos e resolvidos
- `historico.html`: gráficos por torre e período
- `luminarias.html`: lista e cadastro de torres

As telas consultam a API a cada 5 segundos (polling). O fundo do mapa é um desenho esquemático feito em SVG (`js/painel.js`).
