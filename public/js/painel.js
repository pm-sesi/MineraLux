// Painel principal: resumo, mapa 2D, detalhe da torre e alertas ativos.
const NS = 'http://www.w3.org/2000/svg';
const mapa = document.getElementById('mapa');
let torres = [];
let selecionada = null;
let arrastando = null; // {id, dx, dy, x, y}
let limiteOffline = 60;
let operador = false;

function svg(tag, atributos = {}, ...filhos) {
  const e = document.createElementNS(NS, tag);
  for (const [k, v] of Object.entries(atributos)) e.setAttribute(k, v);
  for (const f of filhos) if (f) e.append(f);
  return e;
}

function desenharFundo() {
  mapa.append(
    svg('rect', { width: 1000, height: 600, fill: '#e8e3d6' }),
    // bancadas da cava (curvas de nível estilizadas)
    svg('ellipse', { cx: 520, cy: 330, rx: 430, ry: 250, fill: '#ddd6c4', stroke: '#c9c0a8', 'stroke-width': 2 }),
    svg('ellipse', { cx: 520, cy: 330, rx: 330, ry: 190, fill: '#d2c9b2', stroke: '#c0b69b', 'stroke-width': 2 }),
    svg('ellipse', { cx: 520, cy: 330, rx: 230, ry: 130, fill: '#c7bda3', stroke: '#b5aa8d', 'stroke-width': 2 }),
    svg('ellipse', { cx: 520, cy: 330, rx: 120, ry: 65, fill: '#bdb297', stroke: '#a99e81', 'stroke-width': 2 }),
    svg('path', { d: 'M40 540 C 200 480, 300 520, 420 440 S 700 330, 960 120', fill: 'none', stroke: '#a8a08c', 'stroke-width': 14, 'stroke-linecap': 'round', opacity: .55 }),
    svg('text', { x: 24, y: 586, 'font-size': 12, fill: '#7a735f' }, document.createTextNode('Mapa esquemático (sem escala)')));
  mapa.lastChild.setAttribute('font-family', 'system-ui, sans-serif');
}

function pontoSvg(ev) {
  const p = mapa.createSVGPoint();
  p.x = ev.clientX; p.y = ev.clientY;
  return p.matrixTransform(mapa.getScreenCTM().inverse());
}

function desenharTorres() {
  mapa.querySelectorAll('.torre').forEach(n => n.remove());
  for (const t of torres) {
    const x = arrastando && arrastando.id === t.id ? arrastando.x : t.pos_x;
    const y = arrastando && arrastando.id === t.id ? arrastando.y : t.pos_y;
    const g = svg('g', {
      class: 'torre ' + t.estado + (t.id === selecionada ? ' selecionada' : '') + (operador ? ' arrastavel' : ''),
      transform: `translate(${x} ${y})`, tabindex: 0, role: 'button',
      'aria-label': `${t.codigo}, ${ESTADOS[t.estado]}`, 'data-id': t.id,
    });
    g.append(
      svg('circle', { class: 'pulso', r: 20 }),
      svg('circle', { class: 'selecao', r: 30 }),
      svg('circle', { class: 'anel', r: 20 }),
      svg('text', { class: 'tag', y: 4 }, document.createTextNode(t.origem === 'real' ? 'ESP' : 'SIM')),
      svg('text', { class: 'rotulo', y: 44 }, document.createTextNode(t.codigo)));
    g.querySelector('.tag').style.fill = '#1c2430';
    g.addEventListener('pointerdown', (ev) => iniciarArrasto(ev, t, g));
    g.addEventListener('keydown', (ev) => { if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); selecionar(t.id); } });
    mapa.append(g);
  }
}

function iniciarArrasto(ev, t, g) {
  selecionar(t.id);
  if (!operador) return;
  const p = pontoSvg(ev);
  arrastando = { id: t.id, dx: p.x - t.pos_x, dy: p.y - t.pos_y, x: t.pos_x, y: t.pos_y, moveu: false };
  g.classList.add('arrastando');
  g.setPointerCapture(ev.pointerId);
  g.addEventListener('pointermove', mover);
  g.addEventListener('pointerup', soltar, { once: true });
  g.addEventListener('pointercancel', soltar, { once: true });
}

function mover(ev) {
  if (!arrastando) return;
  const p = pontoSvg(ev);
  arrastando.x = Math.round(Math.max(20, Math.min(980, p.x - arrastando.dx)));
  arrastando.y = Math.round(Math.max(20, Math.min(530, p.y - arrastando.dy)));
  arrastando.moveu = true;
  ev.currentTarget.setAttribute('transform', `translate(${arrastando.x} ${arrastando.y})`);
}

async function soltar(ev) {
  ev.currentTarget.removeEventListener('pointermove', mover);
  const a = arrastando;
  if (!a || !a.moveu) { arrastando = null; return; }
  const t = torres.find(x => x.id === a.id);
  try {
    await api('luminarias.php', { metodo: 'POST', corpo: { acao: 'mover', id: a.id, pos_x: a.x, pos_y: a.y } });
    t.pos_x = a.x; t.pos_y = a.y;
    aviso(`${t.codigo} movida no mapa.`);
  } catch (e) { aviso(e.message, true); }
  arrastando = null;
  desenharTorres();
}

function selecionar(id) {
  selecionada = id;
  mapa.querySelectorAll('.torre').forEach(g => g.classList.toggle('selecionada', Number(g.dataset.id) === id));
  desenharDetalhe();
}

function metrica(nome, valor, extra) {
  return el('div', { class: 'metrica' }, el('span', { texto: nome }), el('b', { texto: valor }), extra || null);
}

async function enviarComando(t, acao, valor) {
  try {
    const corpo = { luminaria_id: t.id, acao };
    if (valor !== undefined) corpo.valor = valor;
    await api('comandos.php', { metodo: 'POST', corpo });
    aviso(`Comando enviado a ${t.codigo}. Será aplicado na próxima comunicação da torre.`);
    carregar();
  } catch (e) { aviso(e.message, true); }
}

function textoComando(c) {
  if (!c) return 'Nenhum comando enviado.';
  const nomes = { ligar: 'Ligar', desligar: 'Desligar', dimerizar: 'Brilho ' + c.valor + '%' };
  return `Último comando: ${nomes[c.acao]} — ${c.entregue ? 'entregue à torre' : 'aguardando a torre'}.`;
}

function desenharDetalhe() {
  const caixa = document.getElementById('detalhe');
  const t = torres.find(x => x.id === selecionada);
  caixa.replaceChildren();
  if (!t) {
    caixa.append(el('h2', { texto: 'Torre selecionada' }), el('div', { class: 'vazio', texto: 'Clique em uma torre do mapa.' }));
    return;
  }
  const l = t.leitura;
  caixa.append(
    el('h2', {}, t.nome, seloEstado(t.estado)),
    el('div', {}, el('span', { class: 'selo ' + t.origem, texto: t.origem === 'real' ? 'Protótipo ESP32' : 'Simulada' }),
      ' ', el('small', { texto: 'Última leitura: ' + tempoRelativo(t.segundos_sem_dados) })));
  if (l) {
    const bat = l.bateria;
    caixa.append(el('div', { class: 'metricas' },
      metrica('Temperatura', fmt(l.temperatura, 1, ' °C')),
      metrica('Umidade', fmt(l.umidade, 0, ' %')),
      metrica('Luminosidade', fmt(l.luminosidade, 0, ' %'), el('small', { texto: 'relativa, não é lux' })),
      metrica('Consumo', fmt(l.consumo_w, 1, ' W'), el('small', { texto: 'simulado' })),
      metrica('Bateria', fmt(bat, 0, ' %'),
        bat === null ? null : el('div', { class: 'barra' }, el('i', { class: bat < 20 ? 'baixa' : '', style: `width:${Math.max(0, Math.min(100, bat))}%` }))),
      metrica('Alimentação', l.alimentacao === 'solar' ? 'Solar' : l.alimentacao === 'bateria' ? 'Bateria' : '—')));
  } else {
    caixa.append(el('div', { class: 'vazio', texto: 'Esta torre ainda não enviou leituras.' }));
  }
  caixa.append(el('small', { texto: `Posição no mapa: ${t.pos_x}, ${t.pos_y}` }));
  if (operador) {
    const valorBrilho = el('output', { texto: '100%' });
    const slider = el('input', { type: 'range', min: 0, max: 100, step: 10, value: 100, 'aria-label': 'Brilho' });
    slider.addEventListener('input', () => { valorBrilho.textContent = slider.value + '%'; });
    caixa.append(el('h3', { texto: 'Comando remoto', style: 'margin-top:.9rem' }),
      el('div', { class: 'acoes' },
        el('button', { class: 'botao', type: 'button', texto: 'Ligar', onclick: () => enviarComando(t, 'ligar') }),
        el('button', { class: 'botao', type: 'button', texto: 'Desligar', onclick: () => enviarComando(t, 'desligar') }),
        el('div', { class: 'slider' }, slider, valorBrilho,
          el('button', { class: 'botao principal', type: 'button', texto: 'Aplicar', onclick: () => enviarComando(t, 'dimerizar', Number(slider.value)) }))),
      el('small', { texto: textoComando(t.ultimo_comando) }));
  } else if (t.ultimo_comando) {
    caixa.append(el('small', { texto: textoComando(t.ultimo_comando) }));
  }
}

function desenharResumo() {
  const cont = (f) => torres.filter(f).length;
  const itens = [
    ['Torres', torres.length, ''], ['Normais', cont(t => t.estado === 'ok'), 'ok'],
    ['Atenção / visibilidade', cont(t => t.estado === 'atencao' || t.estado === 'baixa_visibilidade'), 'atencao'],
    ['Com falha', cont(t => t.estado === 'falha'), 'falha'], ['Sem comunicação', cont(t => t.estado === 'offline'), 'offline'],
  ];
  document.getElementById('resumo').replaceChildren(...itens.map(([n, v, c]) =>
    el('div', { class: 'resumo ' + c }, el('b', { texto: v }), el('span', { texto: n }))));
}

function desenharAlertas(lista) {
  const ul = document.getElementById('alertas');
  ul.replaceChildren();
  if (!lista.length) { ul.append(el('li', { class: 'vazio', texto: 'Nenhum alerta ativo.' })); return; }
  for (const a of lista) ul.append(itemAlerta(a, { botaoTratar: true, aoTratar: (id) => tratarAlerta(id, carregar) }));
}

async function carregar() {
  const [l, a] = await Promise.all([api('luminarias.php'), api('alertas.php', { consulta: { status: 'ativos', limite: 20 } })]);
  torres = l.luminarias;
  limiteOffline = l.limite_offline_s;
  if (selecionada === null && torres.length) selecionada = torres[0].id;
  if (!arrastando) desenharTorres();
  desenharResumo();
  desenharDetalhe();
  desenharAlertas(a.alertas);
}

(async () => {
  const usuario = await iniciarPagina();
  operador = usuario.perfil === 'operador';
  document.getElementById('dica-mapa').textContent = operador
    ? 'Arraste uma torre para mudar a posição. Clique para ver os detalhes.'
    : 'Clique em uma torre para ver os detalhes. Apenas o operador pode mover as torres.';
  desenharFundo();
  atualizarPeriodicamente(carregar);
})();
