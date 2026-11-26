// Funções comuns a todas as páginas do MineraLux.
// Todo texto vindo da API é inserido com textContent (nunca innerHTML) para evitar XSS.
const API = '../api/';
const INTERVALO_MS = 5000;

const ESTADOS = {
  ok: 'Normal', atencao: 'Atenção', falha: 'Falha', offline: 'Sem comunicação',
  baixa_visibilidade: 'Baixa visibilidade', sem_dados: 'Sem dados',
};
const TIPOS_ALERTA = {
  bateria_baixa: 'Bateria baixa', temperatura_alta: 'Temperatura alta', baixa_visibilidade: 'Baixa visibilidade',
  sem_comunicacao: 'Sem comunicação', falha_sensor_luz: 'Falha no sensor de luz',
  falha_sensor_temperatura: 'Falha no sensor de temperatura',
};
const STATUS_ALERTA = { aberto: 'Aberto', tratado: 'Em tratamento', resolvido: 'Resolvido' };

let usuarioLogado = null;

function el(tag, atributos = {}, ...filhos) {
  const e = document.createElement(tag);
  for (const [k, v] of Object.entries(atributos)) {
    if (k === 'class') e.className = v;
    else if (k === 'texto') e.textContent = v;
    else if (k.startsWith('on')) e.addEventListener(k.slice(2), v);
    else if (v !== false && v !== null && v !== undefined) e.setAttribute(k, v === true ? '' : v);
  }
  for (const f of filhos.flat()) {
    if (f === null || f === undefined || f === false) continue;
    e.append(f.nodeType ? f : document.createTextNode(String(f)));
  }
  return e;
}

async function api(arquivo, { metodo = 'GET', corpo = null, consulta = null } = {}) {
  let url = API + arquivo;
  if (consulta) url += '?' + new URLSearchParams(consulta);
  const opcoes = { method: metodo, credentials: 'same-origin' };
  if (corpo !== null) {
    opcoes.headers = { 'Content-Type': 'application/json' };
    opcoes.body = JSON.stringify(corpo);
  }
  let resp;
  try {
    resp = await fetch(url, opcoes);
  } catch (e) {
    const err = new Error('Sem conexão com o servidor.');
    err.rede = true;
    throw err;
  }
  let dados = {};
  try { dados = await resp.json(); } catch (e) { /* resposta sem JSON */ }
  if (resp.status === 401 && !location.pathname.endsWith('index.html') && !location.pathname.endsWith('/')) {
    location.href = 'index.html';
    throw new Error('Sessão expirada.');
  }
  if (!resp.ok) {
    const err = new Error(dados.erro || 'Erro ao falar com o servidor (' + resp.status + ').');
    err.status = resp.status;
    throw err;
  }
  return dados;
}

function aviso(texto, erro = false) {
  const t = el('div', { class: 'toast' + (erro ? ' erro' : ''), role: 'status', texto });
  document.body.append(t);
  setTimeout(() => t.remove(), 3500);
}

function fmt(valor, casas = 1, sufixo = '') {
  if (valor === null || valor === undefined) return '—';
  return Number(valor).toLocaleString('pt-BR', { minimumFractionDigits: casas, maximumFractionDigits: casas }) + sufixo;
}

function tempoRelativo(segundos) {
  if (segundos === null || segundos === undefined) return 'nunca';
  if (segundos < 5) return 'agora';
  if (segundos < 60) return 'há ' + segundos + ' s';
  if (segundos < 3600) return 'há ' + Math.floor(segundos / 60) + ' min';
  if (segundos < 86400) return 'há ' + Math.floor(segundos / 3600) + ' h';
  return 'há ' + Math.floor(segundos / 86400) + ' d';
}

function dataHoraBR(texto) {
  // texto no formato "AAAA-MM-DD HH:MM:SS"
  if (!texto) return '—';
  const [d, h] = texto.split(' ');
  const [a, m, di] = d.split('-');
  return di + '/' + m + '/' + a + ' ' + h.slice(0, 5);
}

const PAGINAS = [
  ['painel.html', 'Painel'], ['alertas.html', 'Alertas'], ['historico.html', 'Histórico'], ['luminarias.html', 'Luminárias'],
];

// Verifica a sessão, desenha o topo e devolve o usuário.
async function iniciarPagina() {
  const { usuario } = await api('auth.php');
  usuarioLogado = usuario;
  const atual = location.pathname.split('/').pop() || 'index.html';
  const topo = el('header', { class: 'topo' },
    el('div', { class: 'marca' }, 'Minera', el('span', { texto: 'Lux' })),
    el('nav', { class: 'menu', 'aria-label': 'Principal' },
      PAGINAS.map(([href, nome]) => el('a', { href, texto: nome, 'aria-current': href === atual ? 'page' : false }))),
    el('div', { class: 'conexao', id: 'conexao', role: 'status' }, el('i'), el('span', { texto: 'Conectado' })),
    el('div', { class: 'usuario' },
      el('span', { texto: usuario.nome }),
      el('span', { class: 'perfil', texto: usuario.perfil === 'operador' ? 'Operador' : 'Manutenção' }),
      el('button', { class: 'botao', type: 'button', texto: 'Sair', onclick: sair })));
  document.body.prepend(topo);
  return usuario;
}

async function sair() {
  try { await api('auth.php', { metodo: 'POST', corpo: { acao: 'logout' } }); } catch (e) { /* segue para o login */ }
  location.href = 'index.html';
}

function marcarConexao(ok) {
  const c = document.getElementById('conexao');
  if (!c) return;
  c.classList.toggle('erro', !ok);
  c.querySelector('span').textContent = ok ? 'Conectado' : 'Sem conexão com o servidor';
}

// Executa a função agora e a cada 5 s. Pausa quando a aba está escondida.
function atualizarPeriodicamente(fn) {
  const rodar = async () => {
    try { await fn(); marcarConexao(true); }
    catch (e) { if (e.rede) marcarConexao(false); else if (e.status !== 401) aviso(e.message, true); }
  };
  rodar();
  setInterval(() => { if (!document.hidden) rodar(); }, INTERVALO_MS);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) rodar(); });
}

function seloEstado(estado) {
  return el('span', { class: 'selo ' + estado, texto: ESTADOS[estado] || estado });
}

function itemAlerta(a, { botaoTratar = false, aoTratar = null } = {}) {
  const tratavel = botaoTratar && a.status === 'aberto' && usuarioLogado && usuarioLogado.perfil === 'manutencao';
  return el('li', { class: 'alerta ' + a.nivel + (a.status === 'tratado' ? ' tratado' : '') },
    el('div', { class: 'linha' },
      el('strong', { texto: (a.codigo ? a.codigo + ' · ' : '') + (TIPOS_ALERTA[a.tipo] || a.tipo) }),
      el('small', { texto: (a.nivel === 'critico' ? 'Crítico' : 'Atenção') + ' · ' + STATUS_ALERTA[a.status] })),
    el('div', { texto: a.mensagem }),
    a.criado_em ? el('small', { texto: 'Aberto em ' + dataHoraBR(a.criado_em) + (a.tratado_por ? ' · tratado por ' + a.tratado_por : '') }) : null,
    tratavel ? el('div', { class: 'acoes' },
      el('button', { class: 'botao principal', type: 'button', texto: 'Marcar como em tratamento', onclick: () => aoTratar(a.id) })) : null);
}

async function tratarAlerta(id, depois) {
  try {
    await api('alertas.php', { metodo: 'POST', corpo: { acao: 'tratar', id } });
    aviso('Alerta marcado como em tratamento.');
    depois();
  } catch (e) { aviso(e.message, true); }
}
