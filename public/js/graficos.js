// Gráfico de linha simples em SVG (sem bibliotecas externas).
function graficoLinha({ titulo, unidade, pontos, campo, cor, min = null, max = null, casas = 1 }) {
  const NS = 'http://www.w3.org/2000/svg';
  const L = 640, A = 260, m = { e: 56, d: 16, t: 14, b: 34 };
  const caixa = el('div', { class: 'cartao grafico' }, el('h3', { texto: titulo + (unidade ? ' (' + unidade + ')' : '') }));
  const dados = pontos.map(p => ({ t: new Date(p.data_hora.replace(' ', 'T')).getTime(), v: p[campo] })).filter(d => d.v !== null);
  if (dados.length < 2) { caixa.append(el('div', { class: 'vazio', texto: 'Dados insuficientes neste período.' })); return caixa; }

  let vmin = min !== null ? min : Math.min(...dados.map(d => d.v));
  let vmax = max !== null ? max : Math.max(...dados.map(d => d.v));
  if (vmin === vmax) { vmin -= 1; vmax += 1; }
  const pad = (vmax - vmin) * 0.08;
  if (min === null) vmin -= pad;
  if (max === null) vmax += pad;
  const t0 = dados[0].t, t1 = dados[dados.length - 1].t || t0 + 1;
  const x = t => m.e + ((t - t0) / Math.max(1, t1 - t0)) * (L - m.e - m.d);
  const y = v => A - m.b - ((v - vmin) / (vmax - vmin)) * (A - m.b - m.t);

  const s = document.createElementNS(NS, 'svg');
  s.setAttribute('viewBox', `0 0 ${L} ${A}`);
  s.setAttribute('role', 'img');
  s.setAttribute('aria-label', `Gráfico de ${titulo}: de ${fmt(Math.min(...dados.map(d => d.v)), casas)} a ${fmt(Math.max(...dados.map(d => d.v)), casas)} ${unidade || ''}`);
  const add = (tag, attrs, texto) => {
    const e = document.createElementNS(NS, tag);
    for (const [k, v] of Object.entries(attrs)) e.setAttribute(k, v);
    if (texto !== undefined) e.textContent = texto;
    s.append(e); return e;
  };
  for (let i = 0; i <= 4; i++) {
    const v = vmin + ((vmax - vmin) * i) / 4;
    add('line', { class: 'grade', x1: m.e, x2: L - m.d, y1: y(v), y2: y(v) });
    add('text', { x: m.e - 6, y: y(v) + 4, 'text-anchor': 'end' }, fmt(v, casas));
  }
  add('line', { class: 'eixo', x1: m.e, x2: L - m.d, y1: A - m.b, y2: A - m.b });
  const longo = (t1 - t0) > 86400000;
  for (let i = 0; i <= 4; i++) {
    const t = t0 + ((t1 - t0) * i) / 4;
    const d = new Date(t);
    const curto = (t1 - t0) < 600000;
    const hora = d.toLocaleTimeString('pt-BR', curto ? { hour: '2-digit', minute: '2-digit', second: '2-digit' } : { hour: '2-digit', minute: '2-digit' });
    const rot = longo ? d.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' }) + ' ' + hora : hora;
    add('text', { x: x(t), y: A - 10, 'text-anchor': i === 0 ? 'start' : i === 4 ? 'end' : 'middle' }, rot);
  }
  add('polyline', { class: 'linha-dado', stroke: cor, points: dados.map(d => `${x(d.t).toFixed(1)},${y(d.v).toFixed(1)}`).join(' ') });
  caixa.append(s);
  return caixa;
}
