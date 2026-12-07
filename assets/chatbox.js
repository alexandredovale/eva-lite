(() => {
  'use strict';
  const script = document.currentScript;
  if (!script || document.querySelector('[data-chatbox-ia-wl]')) return;
  const base = new URL('../', script.src);
  const endpoint = new URL('api.php', base);
  const svgNS = 'http://www.w3.org/2000/svg';

  const paths = {
    chat: '<path d="M44.9 176A96 96 0 1 1 80 211.1L24 232Z"/><path d="M96 112h64M96 144h64"/>',
    close: '<path d="m64 64 128 128M192 64 64 192"/>',
    send: '<path d="m223.9 32.1-58.2 192a8 8 0 0 1-14.9.9L112 144 31 105.2a8 8 0 0 1 .9-14.9l192-58.2ZM112 144 224 32"/>',
    reset: '<path d="M24 56v64h64M24 120a104 104 0 1 1 28.6 80"/>',
    shield: '<path d="M40 112V56a8 8 0 0 1 8-8h160a8 8 0 0 1 8 8v56c0 84-88 104-88 104S40 196 40 112Z"/><path d="m88 128 24 24 56-56"/>',
    ghost: '<path d="M48 224V104a80 80 0 0 1 160 0v120l-32-16-24 16-24-16-24 16-24-16Z"/><circle cx="100" cy="116" r="12" fill="currentColor" stroke="none"/><circle cx="156" cy="116" r="12" fill="currentColor" stroke="none"/>',
    external: '<path d="M64 192 192 64M80 64h112v112"/>',
  };

  let brand = {
    organizationName: 'EVA Lite',
    assistantName: 'EVA Assistant',
    assistantCaption: 'Digital Support | AI',
    tooltipText: 'How can I help?',
    welcomeEyebrow: 'INTELLIGENT SUPPORT',
    welcomeTitle: 'How can we help?',
    welcomeGreeting: 'Hello! How can I help you today?',
    inputPlaceholder: 'Type your question...',
    statusReady: 'Ask your question.',
    contactLabel: 'Contact Us',
    contactUrl: '#',
    privacyNote: 'Questions and relevant history are sent to AI providers. This session uses temporary conversational storage. Do not send sensitive personal information.',
    aiNote: 'This AI assistant may make mistakes. If you have questions, contact ',
  };

  function el(tag, name = '', text) {
    const node = document.createElement(tag);
    if (name) node.className = name;
    if (text !== undefined) node.textContent = text;
    return node;
  }
  function icon(name) {
    const svg = document.createElementNS(svgNS, 'svg');
    for (const [key, value] of Object.entries({viewBox:'0 0 256 256', fill:'none', stroke:'currentColor', 'stroke-width':'16', 'stroke-linecap':'round', 'stroke-linejoin':'round', 'aria-hidden':'true', focusable:'false'})) {
      svg.setAttribute(key, value);
    }
    svg.innerHTML = paths[name];
    return svg;
  }

  const host = el('div');
  host.lang = 'en';
  host.setAttribute('data-chatbox-ia-wl', '');
  const shadow = host.attachShadow({mode:'open'});
  const css = el('link');
  css.rel = 'stylesheet';
  const cssURL = new URL('assets/chatbox.css', base);
  const version = new URL(script.src).searchParams.get('v');
  if (version) cssURL.searchParams.set('v', version);
  css.href = cssURL.href;
  css.addEventListener('load', () => host.setAttribute('data-ready', ''), {once:true});
  css.addEventListener('error', () => host.remove(), {once:true});
  shadow.append(css);

  const launcher = el('button', 'cb-launcher');
  launcher.type = 'button';
  launcher.setAttribute('aria-label', 'Open chat');
  launcher.setAttribute('aria-expanded', 'false');
  launcher.setAttribute('aria-controls', 'cb-wl-panel');
  const tooltipEl = el('span', 'cb-tooltip', brand.tooltipText);
  launcher.append(icon('chat'), tooltipEl);

  const backdrop = el('div', 'cb-backdrop');
  backdrop.hidden = true;

  const panel = el('section', 'cb-panel');
  panel.id = 'cb-wl-panel';
  panel.hidden = true;
  panel.setAttribute('role', 'dialog');
  panel.setAttribute('aria-label', brand.assistantName);
  panel.setAttribute('aria-modal', 'false');

  const header = el('header', 'cb-header');
  const brandIcon = el('span', 'cb-brand-icon');
  brandIcon.append(icon('chat'));
  const brandBox = el('div', 'cb-brand');
  const brandNameEl = el('span', 'cb-brand-name', brand.organizationName);
  const brandCaptionEl = el('span', 'cb-brand-caption', brand.assistantCaption);
  brandBox.append(brandNameEl, brandCaptionEl);
  const closeButton = el('button', 'cb-close');
  closeButton.type = 'button';
  closeButton.setAttribute('aria-label', 'Close chat');
  closeButton.append(icon('close'));
  header.append(brandIcon, brandBox, closeButton);

  const viewport = el('main', 'cb-viewport');
  viewport.setAttribute('role', 'log');
  viewport.setAttribute('aria-live', 'polite');
  viewport.setAttribute('aria-relevant', 'additions');

  const form = el('form', 'cb-composer');
  const inputRow = el('div', 'cb-input-row');
  const label = el('label', 'cb-sr-only', 'Your question');
  label.htmlFor = 'cb-wl-question';
  const input = el('textarea', 'cb-question');
  input.id = label.htmlFor;
  input.name = 'message';
  input.rows = 2;
  input.maxLength = 800;
  input.placeholder = brand.inputPlaceholder;
  input.autocomplete = 'off';
  input.setAttribute('enterkeyhint', 'send');
  const send = el('button', 'cb-send');
  send.type = 'submit';
  send.setAttribute('aria-label', 'Send question');
  send.append(icon('send'));
  inputRow.append(input, send);

  const inputMeta = el('div', 'cb-input-meta');
  const status = el('span', 'cb-input-status', 'Preparing your conversation...');
  status.setAttribute('role', 'status');
  const count = el('span', 'cb-count', '0/800');
  count.setAttribute('aria-hidden', 'true');
  inputMeta.append(status, count);
  form.append(label, inputRow, inputMeta);

  const footer = el('footer', 'cb-footer');
  const reset = el('button', 'cb-reset');
  reset.type = 'button';
  reset.append(icon('reset'), el('span', '', 'New conversation'));
  const privacyButton = el('button', 'cb-privacy-button');
  privacyButton.type = 'button';
  privacyButton.setAttribute('aria-expanded', 'false');
  privacyButton.append(icon('shield'), el('span', '', 'Privacy'));
  const aiButton = el('button', 'cb-privacy-button');
  aiButton.type = 'button';
  aiButton.setAttribute('aria-expanded', 'false');
  aiButton.append(icon('ghost'), el('span', '', 'AI'));
  const footerActions = el('div', 'cb-footer-actions');
  footerActions.append(privacyButton, aiButton);
  footer.append(reset, footerActions);

  const privacy = el('aside', 'cb-privacy-note', brand.privacyNote);
  privacy.hidden = true;
  privacy.setAttribute('role', 'note');

  const aiNotice = el('aside', 'cb-privacy-note');
  aiNotice.hidden = true;
  aiNotice.setAttribute('role', 'note');

  function renderAiNotice() {
    aiNotice.replaceChildren();
    aiNotice.append(document.createTextNode(brand.aiNote.trimEnd() + ' '));
    const contactLink = el('a', 'cb-link', brand.contactLabel);
    contactLink.href = brand.contactUrl;
    contactLink.target = '_blank';
    contactLink.rel = 'noopener noreferrer';
    aiNotice.append(contactLink, document.createTextNode('.'));
  }
  renderAiNotice();

  panel.append(header, viewport, privacy, aiNotice, form, footer);
  shadow.append(backdrop, panel, launcher);
  (document.body || document.documentElement).append(host);

  let opened = false, busy = false, csrf = '', bootPromise = null;
  let previousFocus = null, previousOverflow = null;
  const mobile = window.matchMedia('(max-width: 760px)');

  function applyBrand(newBrand) {
    if (!newBrand || typeof newBrand !== 'object') return;
    brand = {...brand, ...newBrand};
    brandNameEl.textContent = brand.organizationName;
    brandCaptionEl.textContent = brand.assistantCaption;
    tooltipEl.textContent = brand.tooltipText;
    panel.setAttribute('aria-label', `${brand.assistantName} — ${brand.organizationName}`);
    privacy.textContent = brand.privacyNote;
    renderAiNotice();

    if (brand.theme && typeof brand.theme === 'object') {
      const map = {
        primary_bg: '--cb-primary-bg',
        primary_bg_hover: '--cb-primary-bg-hover',
        primary_border: '--cb-primary-border',
        primary_ink: '--cb-primary-ink',
        header_bg: '--cb-header-bg',
        user_bubble_bg: '--cb-user-bg',
        user_bubble_border: '--cb-user-border',
        user_bubble_ink: '--cb-user-ink',
        link_color: '--cb-link-color',
      };
      for (const [key, cssVar] of Object.entries(map)) {
        if (typeof brand.theme[key] === 'string') {
          host.style.setProperty(cssVar, brand.theme[key]);
        }
      }
    }
  }

  function closeInfo() {
    privacy.hidden = true; aiNotice.hidden = true;
    privacyButton.setAttribute('aria-expanded', 'false'); aiButton.setAttribute('aria-expanded', 'false');
  }
  function toggleInfo(note, button) {
    const show = note.hidden;
    closeInfo(); note.hidden = !show;
    button.setAttribute('aria-expanded', String(show));
  }
  function setModal() {
    const modal = opened && mobile.matches;
    backdrop.hidden = !modal;
    panel.setAttribute('aria-modal', String(modal));
    if (modal && previousOverflow === null) {
      previousOverflow = document.documentElement.style.overflow;
      document.documentElement.style.overflow = 'hidden';
    } else if (!modal && previousOverflow !== null) {
      document.documentElement.style.overflow = previousOverflow;
      previousOverflow = null;
    }
  }
  function controls() {
    const locked = busy || !csrf;
    input.disabled = locked;
    send.disabled = locked || input.value.trim().length < 2;
    reset.disabled = locked;
    form.setAttribute('aria-busy', String(busy));
    input.placeholder = busy ? 'Please wait for the response...' : brand.inputPlaceholder;
    status.textContent = busy ? 'Looking up information...' : csrf ? brand.statusReady : 'Open the chat to start a conversation.';
    count.textContent = `${input.value.length}/800`;
  }
  function richText(target, text) {
    const unescape = value => value.replace(/\\([\\`*_\[\]<>])/g, '$1');
    const pattern = /\[([^\]\n]+)\]\(([^\s)]+)\)/g;
    let cursor = 0;
    for (const match of text.matchAll(pattern)) {
      target.append(document.createTextNode(unescape(text.slice(cursor, match.index))));
      let url;
      try { url = new URL(match[2]); } catch { url = null; }
      if (url && ['http:', 'https:', 'tel:', 'mailto:'].includes(url.protocol)) {
        const a = el('a', 'cb-link', unescape(match[1]));
        a.href = url.href;
        if (['http:', 'https:'].includes(url.protocol)) {
          a.target = '_blank'; a.rel = 'noopener noreferrer';
          a.setAttribute('aria-label', unescape(match[1]) + ' (opens in a new tab)');
          a.append(icon('external'));
        }
        target.append(a);
      } else target.append(document.createTextNode(unescape(match[1])));
      cursor = match.index + match[0].length;
    }
    target.append(document.createTextNode(unescape(text.slice(cursor))));
  }
  function scrollEnd() { viewport.scrollTop = viewport.scrollHeight; }
  function scrollMessageStart(article) {
    const padding = parseFloat(getComputedStyle(viewport).paddingTop) || 0;
    const top = viewport.scrollTop + article.getBoundingClientRect().top - viewport.getBoundingClientRect().top - padding;
    viewport.scrollTop = Math.max(0, top);
  }
  function message(role, content) {
    const article = el('article', 'cb-message cb-message-' + role);
    article.setAttribute('aria-label', role === 'user' ? 'You' : brand.assistantName);
    const name = el('span', 'cb-message-name', role === 'user' ? 'YOU' : brand.assistantName);
    const body = el('div', 'cb-message-body');
    if (role === 'user') body.textContent = content;
    else for (const part of content.parts) {
      if (part.type === 'list' && Array.isArray(part.items)) {
        const list = el('ul', 'cb-list');
        part.items.forEach(text => { const li = el('li'); richText(li, text); list.append(li); });
        body.append(list);
      } else if (typeof part.text === 'string') {
        const p = el(part.type === 'heading' ? 'h3' : 'p');
        richText(p, part.text); body.append(p);
      }
    }
    article.append(name, body); viewport.append(article); return article;
  }
  function welcome() {
    viewport.replaceChildren();
    const box = el('div', 'cb-welcome');
    box.append(el('div', 'cb-eyebrow', brand.welcomeEyebrow), el('h2', 'cb-title', brand.welcomeTitle));
    viewport.append(box);
    message('assistant', {parts:[{type:'paragraph', text:brand.welcomeGreeting}]});
    viewport.scrollTop = 0;
  }
  function notice(text) {
    const note = el('p', 'cb-notice', text);
    note.setAttribute('role', 'status'); viewport.append(note); scrollEnd();
  }
  async function request(payload, timeout = 120000) {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), timeout);
    try {
      const headers = {Accept:'application/json'};
      if (payload) { headers['Content-Type'] = 'application/json'; headers['X-CSRF-Token'] = csrf; }
      const response = await fetch(endpoint.href, {method:payload ? 'POST' : 'GET', credentials:'same-origin', cache:'no-store', headers, signal:controller.signal, ...(payload ? {body:JSON.stringify(payload)} : {})});
      let result;
      try { result = await response.json(); } catch { throw new Error('Chat could not be reached. Please try again later.'); }
      if (!response.ok || !result.ok) {
        const error = new Error(typeof result.message === 'string' ? result.message : 'Your request could not be completed.');
        error.code = result.code; error.retryAfter = result.retryAfter || 0; throw error;
      }
      return result;
    } catch (error) {
      if (error.name === 'AbortError') throw new Error('The request took longer than expected. Please wait a moment before trying again.');
      if (error instanceof TypeError) throw new Error('Chat could not be reached. Check your connection and try again.');
      throw error;
    } finally { clearTimeout(timer); }
  }
  function requestId() {
    if (crypto.randomUUID) return crypto.randomUUID();
    return [...crypto.getRandomValues(new Uint8Array(16))].map(x => x.toString(16).padStart(2, '0')).join('');
  }
  async function bootstrap() {
    if (csrf) return;
    if (bootPromise) return bootPromise;
    busy = true; controls();
    bootPromise = request(null, 12000).then(result => {
      csrf = result.csrf;
      applyBrand(result.brand);
      welcome();
      for (const item of result.messages) message(item.role, item.role === 'user' ? item.text : item.reply);
      if (result.messages.length) scrollMessageStart(viewport.lastElementChild);
    }).catch(error => { notice(error.message); }).finally(() => {
      busy = false; bootPromise = null; controls();
      if (opened && csrf) input.focus({preventScroll:true});
    });
    return bootPromise;
  }
  async function submit(event) {
    event.preventDefault();
    if (busy || !csrf) return;
    const question = input.value.trim();
    if (question.length < 2 || question.length > 800) return;
    busy = true; closeInfo(); controls();
    const userMessage = message('user', question);
    const pending = el('div', 'cb-thinking');
    pending.append(el('span', 'cb-thinking-dots'), el('span', '', 'Looking up information...'));
    viewport.append(pending); scrollEnd();
    input.value = ''; controls();
    try {
      const result = await request({action:'message', message:question, requestId:requestId()});
      pending.remove();
      const replyMessage = message('assistant', result.reply);
      scrollMessageStart(replyMessage);
    } catch (error) {
      pending.remove();
      if (error.code === 'moderation') userMessage.remove();
      if (error.code === 'csrf' || error.code === 'session') csrf = '';
      notice(error.message);
      if (error.retryAfter) notice(`You can try again in ${error.retryAfter} seconds.`);
    } finally {
      busy = false; controls();
      if (opened && csrf) input.focus({preventScroll:true});
    }
  }
  async function newConversation() {
    if (busy || !csrf) return;
    busy = true; controls();
    try {
      const result = await request({action:'reset', requestId:requestId()});
      csrf = result.csrf; input.value = ''; welcome();
    } catch (error) { notice(error.message); if (error.code === 'csrf') csrf = ''; }
    finally { busy = false; controls(); if (opened && csrf) input.focus({preventScroll:true}); }
  }
  async function end() {
    if (busy) return;
    if (!csrf) { close(); return; }
    busy = true; controls();
    try {
      await request({action:'end', requestId:requestId()});
      csrf = ''; input.value = ''; welcome(); close();
    } catch (error) { notice(error.message); }
    finally { busy = false; controls(); }
  }
  function open() {
    if (opened) return;
    opened = true; previousFocus = document.activeElement;
    panel.hidden = false; host.setAttribute('data-open', ''); launcher.setAttribute('aria-expanded', 'true'); setModal();
    closeButton.focus({preventScroll:true});
    if (!csrf) bootstrap(); else if (!busy) input.focus({preventScroll:true});
  }
  function close() {
    opened = false; panel.hidden = true; closeInfo();
    host.removeAttribute('data-open'); launcher.setAttribute('aria-expanded', 'false'); setModal();
    if (previousFocus?.isConnected) previousFocus.focus({preventScroll:true}); else launcher.focus({preventScroll:true});
  }
  launcher.addEventListener('click', () => opened ? close() : open());
  closeButton.addEventListener('click', close); backdrop.addEventListener('click', close);
  form.addEventListener('submit', submit); reset.addEventListener('click', newConversation);
  input.addEventListener('input', controls);
  input.addEventListener('keydown', event => {
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) { event.preventDefault(); if (!busy && !send.disabled) form.requestSubmit(); }
  });
  privacyButton.addEventListener('click', () => toggleInfo(privacy, privacyButton));
  aiButton.addEventListener('click', () => toggleInfo(aiNotice, aiButton));
  mobile.addEventListener('change', setModal);
  shadow.addEventListener('keydown', event => {
    if (!opened) return;
    if (event.key === 'Escape') { event.preventDefault(); close(); }
    if (event.key !== 'Tab' || !mobile.matches) return;
    const focusable = [...panel.querySelectorAll('button:not(:disabled), textarea:not(:disabled), a[href]')];
    const first = focusable[0], last = focusable[focusable.length - 1];
    if (event.shiftKey && shadow.activeElement === first) { event.preventDefault(); last?.focus(); }
    else if (!event.shiftKey && shadow.activeElement === last) { event.preventDefault(); first?.focus(); }
  });
  welcome(); controls();
  window.ChatboxIA = Object.freeze({open, close, end});
})();
