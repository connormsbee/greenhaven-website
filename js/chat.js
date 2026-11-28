/* Green Haven website chat assistant (talks to /chat.php). */
{
  const KEY = 'gh-chat';
  const GREETING = "Hi! I'm the Green Haven assistant. I can answer questions about patios, walls, landscaping, drainage, maintenance or snow removal, and help you book a free estimate. What are you thinking about for your property?";
  const CHIPS = ['Get a free estimate', 'Do you work in my town?', 'Patio questions', 'Snow removal'];

  let msgs = [];
  try { msgs = JSON.parse(sessionStorage.getItem(KEY) || '[]'); } catch (e) { msgs = []; }
  const save = () => { try { sessionStorage.setItem(KEY, JSON.stringify(msgs.slice(-30))); } catch (e) {} };

  const root = document.createElement('div');
  root.className = 'ghc';
  root.innerHTML = `
    <button class="ghc-open" type="button" aria-expanded="false" aria-controls="ghc-panel">
      <img src="/img/favicon.png" alt="" width="26" height="26"><span class="ghc-full">Questions? Chat with us</span><span class="ghc-short">Chat with us</span>
    </button>
    <section class="ghc-panel" id="ghc-panel" role="dialog" aria-label="Green Haven chat assistant" hidden>
      <header><img src="/img/favicon.png" alt="" width="34" height="34"><div><b>Green Haven Assistant</b><small>Answers in seconds · Mon–Sat team follow-up</small></div>
        <button class="ghc-x" type="button" aria-label="Close chat">×</button></header>
      <div class="ghc-log" aria-live="polite"></div>
      <div class="ghc-chips"></div>
      <form class="ghc-form"><label class="ghc-sr" for="ghc-in">Type your message</label>
        <input id="ghc-in" autocomplete="off" maxlength="600" placeholder="Type your question…">
        <button type="submit" aria-label="Send">➤</button></form>
      <p class="ghc-note">AI assistant. For an exact price, book a free on-site estimate or call (484) 588-1664.</p>
    </section>`;
  document.body.appendChild(root);

  const openBtn = root.querySelector('.ghc-open'), panel = root.querySelector('.ghc-panel'),
        log = root.querySelector('.ghc-log'), chips = root.querySelector('.ghc-chips'),
        form = root.querySelector('.ghc-form'), input = root.querySelector('#ghc-in');

  const bubble = (role, text) => {
    const d = document.createElement('div');
    d.className = 'ghc-m ' + (role === 'user' ? 'me' : 'bot');
    d.textContent = text;
    log.appendChild(d); log.scrollTop = log.scrollHeight;
    return d;
  };
  const render = () => {
    log.textContent = '';
    bubble('assistant', GREETING);
    msgs.forEach(m => bubble(m.role, m.content));
    chips.textContent = '';
    if (!msgs.length) CHIPS.forEach(c => {
      const b = document.createElement('button'); b.type = 'button'; b.textContent = c;
      b.addEventListener('click', () => send(c)); chips.appendChild(b);
    });
  };
  const toggle = (open) => {
    panel.hidden = !open; openBtn.setAttribute('aria-expanded', open);
    root.classList.toggle('is-open', open);
    if (open) { render(); setTimeout(() => input.focus(), 50); }
  };

  let busy = false;
  async function send(text) {
    text = (text || '').trim();
    if (!text || busy) return;
    busy = true; chips.textContent = '';
    msgs.push({ role: 'user', content: text }); save(); bubble('user', text);
    const typing = bubble('assistant', '…'); typing.classList.add('typing');
    let reply = "Sorry, I can't answer right now. Please call or text (484) 588-1664, or use the free quote form, and we'll get right back to you.";
    try {
      const r = await fetch('/chat.php', { method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ messages: msgs, page: location.pathname }) });
      const j = await r.json(); if (j && j.reply) reply = j.reply;
    } catch (e) {}
    typing.remove();
    msgs.push({ role: 'assistant', content: reply }); save(); bubble('assistant', reply);
    busy = false; input.focus();
  }

  openBtn.addEventListener('click', () => toggle(panel.hidden));
  root.querySelector('.ghc-x').addEventListener('click', () => toggle(false));
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && !panel.hidden) toggle(false); });
  form.addEventListener('submit', e => { e.preventDefault(); const t = input.value; input.value = ''; send(t); });
}
