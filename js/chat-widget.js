/* Floating chat bubble (bottom-right) for the home and shop pages.
   Guests are asked to log in; customers chat with the shop; admins don't see it.
   Needs js/chat.js and css/chat.css. Uses window.MBNotify (js/notify.js) for unread counts when present. */
(function(){
  "use strict";
  var KEY = 'mb_chat_widget', POLL_MS = 15000;
  var role = null, openNow = false, msgs = [], orders = [], pollTimer = null, unread = 0, el = {};
  function st(v){ try{ if(v === undefined) return localStorage.getItem(KEY); localStorage.setItem(KEY, v); }catch(e){} return null; }
  function api(url, o){
    o = o || {}; o.credentials = 'include';
    if(o.body){ o.headers = {'Content-Type':'application/json'}; o.body = JSON.stringify(o.body); }
    return fetch(url, o).then(function(r){ return r.json().then(function(d){ if(!r.ok) throw new Error(d.error || 'Something went wrong.'); return d; }); });
  }
  function esc(v){ return String(v).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

  function css(){
    var s = document.createElement('style');
    s.textContent =
      '.mbw{position:fixed;right:20px;bottom:20px;z-index:80;font-family:var(--font-body,system-ui);color:var(--ink);}'+
      '.mbw-launch{display:flex;align-items:center;gap:10px;height:54px;padding:0 20px 0 16px;border:0;border-radius:999px;background:var(--brand);color:#fff;font:700 14px var(--font-body,system-ui);cursor:pointer;box-shadow:0 14px 30px -10px rgba(0,0,0,.45);transition:transform .15s ease,box-shadow .15s ease;position:relative;}'+
      ':root[data-theme="dark"] .mbw-launch,:root[data-theme="dark"] .mbw-send{color:#0D1615;}'+
      '@media (prefers-color-scheme: dark){:root:not([data-theme="light"]) .mbw-launch,:root:not([data-theme="light"]) .mbw-send{color:#0D1615;}}'+
      '.mbw-launch:hover{transform:translateY(-2px);box-shadow:0 18px 34px -10px rgba(0,0,0,.5);}'+
      '.mbw-launch svg{width:22px;height:22px;stroke:currentColor;fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round;flex:none;}'+
      '.mbw-dot{position:absolute;top:-5px;right:-3px;min-width:20px;height:20px;padding:0 6px;border-radius:10px;background:var(--accent);color:#12211F;font:700 11.5px/20px var(--font-body,system-ui);text-align:center;box-shadow:0 0 0 2px var(--base,#fff);}'+
      '.mbw-dot[hidden]{display:none;}'+
      '.mbw-hbtn{position:relative;flex:none;background:none;border:1px solid var(--line);border-radius:8px;width:34px;height:34px;display:flex;align-items:center;justify-content:center;color:var(--muted);cursor:pointer;padding:0;transition:border-color .15s ease,color .15s ease;}'+
      '.mbw-hbtn:hover,.mbw-hbtn[aria-expanded="true"]{border-color:var(--brand);color:var(--brand);}'+
      '.mbw-hbtn svg{width:17px;height:17px;stroke:currentColor;fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round;}'+
      '.mbw-hbtn .mbw-dot{top:-6px;right:-6px;min-width:18px;height:18px;line-height:18px;font-size:11px;padding:0 5px;box-shadow:0 0 0 2px var(--surface,#fff);}'+
      '.mbw-panel{display:none;flex-direction:column;width:370px;height:min(540px,calc(100vh - 40px));background:var(--surface);border:1px solid var(--line);border-radius:16px;overflow:hidden;box-shadow:0 30px 60px -20px rgba(0,0,0,.5);}'+
      '.mbw.open .mbw-panel{display:flex;animation:mbwIn .18s ease-out;}'+
      '.mbw.open .mbw-launch{display:none;}'+
      '@keyframes mbwIn{from{opacity:0;transform:translateY(12px) scale(.98);}to{opacity:1;transform:none;}}'+
      '@media (prefers-reduced-motion:reduce){.mbw.open .mbw-panel{animation:none;}.mbw-launch{transition:none;}}'+
      '.mbw-head{display:flex;align-items:center;gap:10px;padding:13px 14px 13px 16px;background:var(--brand);color:#fff;}'+
      ':root[data-theme="dark"] .mbw-head{color:#0D1615;}'+
      '@media (prefers-color-scheme: dark){:root:not([data-theme="light"]) .mbw-head{color:#0D1615;}}'+
      '.mbw-head div{flex:1;min-width:0;}'+
      '.mbw-head b{display:block;font:800 15px var(--font-display,inherit);}'+
      '.mbw-head small{opacity:.85;font-size:12px;}'+
      '.mbw-min{flex:none;width:32px;height:32px;border:0;border-radius:8px;background:rgba(255,255,255,.18);color:inherit;cursor:pointer;display:flex;align-items:center;justify-content:center;}'+
      '.mbw-min:hover{background:rgba(255,255,255,.3);}'+
      '.mbw-min svg{width:18px;height:18px;stroke:currentColor;fill:none;stroke-width:2.2;stroke-linecap:round;stroke-linejoin:round;}'+
      '.mbw .mb-thread{flex:1;max-height:none;min-height:0;padding:14px;}'+
      '.mbw .mb-msg{max-width:88%;}'+
      '.mbw-send{flex:none;border:0;background:var(--brand);color:#fff;border-radius:10px;padding:0 16px;height:40px;font:700 14px var(--font-body,system-ui);cursor:pointer;}'+
      '.mbw-send:disabled{opacity:.5;cursor:default;}'+
      '.mbw .mb-composer{padding:10px 12px;}'+
      '.mbw-gate{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:14px;text-align:center;padding:28px;background:var(--base);color:var(--muted);font-size:14px;line-height:1.5;}'+
      '.mbw-gate b{color:var(--ink);font:800 17px var(--font-display,inherit);}'+
      '.mbw-gate a{display:inline-block;background:var(--brand);color:#fff;text-decoration:none;font-weight:700;border-radius:10px;padding:11px 22px;}'+
      ':root[data-theme="dark"] .mbw-gate a{color:#0D1615;}'+
      '@media (prefers-color-scheme: dark){:root:not([data-theme="light"]) .mbw-gate a{color:#0D1615;}}'+
      '@media (max-width:560px){.mbw{right:12px;bottom:12px;}.mbw-panel{width:calc(100vw - 24px);height:min(560px,calc(100vh - 24px));}.mbw-launch .lbl{display:none;}.mbw-launch{padding:0;width:54px;justify-content:center;}}';
    document.head.appendChild(s);
  }

  function build(){
    css();
    var w = document.createElement('div'); w.className = 'mbw'; w.id = 'mbw';
    w.innerHTML =
      '<button type="button" class="mbw-launch" id="mbwLaunch" aria-expanded="false" aria-controls="mbwPanel" aria-label="Chat with us">'+
        '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v11H9l-5 4z"/></svg><span class="lbl">Chat with us</span><span class="mbw-dot" id="mbwDot" hidden></span></button>'+
      '<section class="mbw-panel" id="mbwPanel" role="dialog" aria-label="Chat with Master Bait\'s Tackle">'+
        '<div class="mbw-head"><div><b>Master Bait\'s Tackle</b><small>Ask us about gear or your order</small></div>'+
        '<button type="button" class="mbw-min" id="mbwMin" aria-label="Minimize chat"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 10l6 6 6-6"/></svg></button></div>'+
        '<div id="mbwBody" style="display:flex;flex-direction:column;flex:1;min-height:0;"></div></section>';
    document.body.appendChild(w);
    el.w = w; el.launch = w.querySelector('#mbwLaunch'); el.dot = w.querySelector('#mbwDot'); el.body = w.querySelector('#mbwBody'); el.min = w.querySelector('#mbwMin');
    el.launch.addEventListener('click', function(){ setOpen(true); });
    el.min.addEventListener('click', function(){ setOpen(false); el.launch.focus(); });
    document.addEventListener('keydown', function(e){ if(e.key === 'Escape' && openNow && !document.querySelector('.opt-overlay.open, .drawer.open')){ setOpen(false); } });
    if(role === 'guest'){
      el.body.innerHTML = '<div class="mbw-gate"><b>Questions? Message us.</b><span>Log in to chat with the shop about gear or your orders. Replies show up right here.</span><a href="login.html">Log in or sign up</a></div>';
    } else {
      el.body.innerHTML =
        '<div class="mb-thread" id="mbwThread" aria-live="polite"></div>'+
        '<div class="mb-composer"><select id="mbwOrder" aria-label="What is this about?"></select>'+
        '<div class="mb-row"><textarea id="mbwText" rows="1" maxlength="2000" placeholder="Write a message…" aria-label="Message"></textarea><button type="button" class="mbw-send" id="mbwSend">Send</button></div></div>';
      el.thread = el.body.querySelector('#mbwThread'); el.order = el.body.querySelector('#mbwOrder'); el.text = el.body.querySelector('#mbwText');
      MBChat.composer({
        textarea: el.text, button: el.body.querySelector('#mbwSend'),
        onSend: function(body){ return api('api/messages.php', {method:'POST', body:{body:body, order_id:el.order.value}}).then(function(){ return load(true); }); },
        onError: function(e){ var h = document.createElement('div'); h.className = 'mb-empty'; h.textContent = e.message; el.thread.appendChild(h); MBChat.toBottom(el.thread); }
      });
    }
    // Messages icon in the page header (next to the bell), so chat is one click away from anywhere on the page.
    var tt = document.getElementById('themeToggle');
    if(tt && tt.parentNode){
      var hb = document.createElement('button');
      hb.type = 'button'; hb.className = 'mbw-hbtn'; hb.setAttribute('aria-label', 'Messages'); hb.setAttribute('aria-expanded', 'false'); hb.setAttribute('aria-controls', 'mbwPanel');
      hb.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v11H9l-5 4z"/></svg><span class="mbw-dot" hidden></span>';
      tt.parentNode.insertBefore(hb, tt);
      hb.addEventListener('click', function(){ setOpen(!openNow); });
      el.hbtn = hb; el.hdot = hb.querySelector('.mbw-dot');
    }
    if(st() === 'open') setOpen(true, true);
  }

  function paint(stick){
    var was = MBChat.atBottom(el.thread);
    el.thread.innerHTML = MBChat.bubbles(msgs, 'customer', 'Hi! Ask us about a product, stock, or your order. We reply here.');
    if(stick || was) MBChat.toBottom(el.thread);
  }
  function sig(a){ return JSON.stringify(a.map(function(m){ return [m.id, m.is_read]; })); }
  function load(stick){
    return api('api/messages.php').then(function(d){
      var changed = sig(d.messages) !== sig(msgs); msgs = d.messages || [];
      if(changed || stick) paint(stick);
      if(openNow && msgs.some(function(m){ return m.sender === 'admin' && !m.is_read; })){
        api('api/messages.php', {method:'PUT'}).then(function(){ msgs.forEach(function(m){ if(m.sender === 'admin') m.is_read = true; }); setUnread(0); if(window.MBNotify) MBNotify.refresh(); }).catch(function(){});
      }
    }).catch(function(){});
  }
  function loadOrders(){
    return api('api/orders.php').then(function(d){
      orders = d.orders || [];
      var keep = el.order.value;
      el.order.innerHTML = '<option value="">General question</option>' + orders.map(function(o){ return '<option value="'+esc(o.id)+'">About order '+esc(o.id)+' ('+esc(o.status)+')</option>'; }).join('');
      el.order.value = keep; if(el.order.value !== keep) el.order.value = '';
    }).catch(function(){ el.order.innerHTML = '<option value="">General question</option>'; });
  }
  function setUnread(n){ unread = n; [el.dot, el.hdot].forEach(function(d){ if(!d) return; d.hidden = !n; d.textContent = n > 99 ? '99+' : n; }); if(el.hbtn) el.hbtn.setAttribute('aria-label', 'Messages' + (n ? ' (' + n + ' unread)' : '')); }

  function setOpen(v, quiet){
    openNow = v; el.w.classList.toggle('open', v); el.launch.setAttribute('aria-expanded', v ? 'true' : 'false'); if(el.hbtn) el.hbtn.setAttribute('aria-expanded', v ? 'true' : 'false');
    st(v ? 'open' : 'min');
    if(v && role !== 'guest'){ load(true); loadOrders(); if(!quiet) setTimeout(function(){ el.text.focus(); }, 60); startPoll(); }
    else clearTimeout(pollTimer);
  }
  function startPoll(){
    clearTimeout(pollTimer);
    pollTimer = setTimeout(function(){ if(openNow){ if(!document.hidden) load(false); startPoll(); } }, POLL_MS);
  }

  function init(){
    fetch('api/me.php', {credentials:'include', cache:'no-store'}).then(function(r){ return r.json(); }).then(function(s){
      role = s && s.role;
      if(role === 'admin') return;                      // the admin has the Messages inbox instead
      if(role !== 'customer') role = 'guest';
      build();
      if(role === 'customer' && window.MBNotify){
        MBNotify.onUpdate(function(d){
          setUnread(openNow ? 0 : (d.messages_unread || 0));
          if(openNow && d.messages_unread) load(false);
        });
      }
    }).catch(function(){});
  }
  if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
