/* Tiny helpers for rendering a conversation. Used by the customer and admin dashboards. */
(function(){
  "use strict";
  function esc(v){ return String(v).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
  function dayLabel(ts){
    var d = new Date(ts*1000), t = new Date(), y = new Date(Date.now() - 86400000);
    if(d.toDateString() === t.toDateString()) return 'Today';
    if(d.toDateString() === y.toDateString()) return 'Yesterday';
    return d.toLocaleDateString('en-PH', {month:'short', day:'numeric', year: d.getFullYear() === t.getFullYear() ? undefined : 'numeric'});
  }
  function clock(ts){ return new Date(ts*1000).toLocaleTimeString('en-PH', {hour:'numeric', minute:'2-digit'}); }

  /* me = 'customer' or 'admin' (whose screen this is). */
  function bubbles(messages, me, emptyText){
    if(!messages.length) return '<div class="mb-empty">'+esc(emptyText)+'</div>';
    var lastMine = -1, i;
    for(i = messages.length - 1; i >= 0; i--){ if(messages[i].sender === me){ lastMine = i; break; } }
    var out = '', prevDay = '';
    messages.forEach(function(m, idx){
      var day = dayLabel(m.ts);
      if(day !== prevDay){ out += '<div class="mb-day">'+esc(day)+'</div>'; prevDay = day; }
      var mine = m.sender === me;
      out += '<div class="mb-msg '+(mine?'me':'them')+'"><div class="mb-bubble">'+esc(m.body)+'</div>'+
        '<div class="mb-meta">'+(m.order_id ? '<span class="mb-tag">'+esc(m.order_id)+'</span>' : '')+'<span>'+clock(m.ts)+'</span>'+
        (mine && idx === lastMine && m.is_read ? '<span>Seen</span>' : '')+'</div></div>';
    });
    return out;
  }
  function toBottom(el){ el.scrollTop = el.scrollHeight; }
  function atBottom(el){ return el.scrollHeight - el.scrollTop - el.clientHeight < 80; }

  /* Wire a textarea + button: Enter sends, Shift+Enter makes a new line. */
  function composer(opts){
    var ta = opts.textarea, btn = opts.button, busy = false;
    function fit(){ ta.style.height = 'auto'; ta.style.height = Math.min(ta.scrollHeight, 130) + 'px'; }
    function send(){
      var body = ta.value.trim(); if(!body || busy) return;
      busy = true; btn.disabled = true;
      Promise.resolve(opts.onSend(body)).then(function(){ ta.value = ''; fit(); }).catch(function(e){ if(opts.onError) opts.onError(e); })
        .then(function(){ busy = false; btn.disabled = false; ta.focus(); });
    }
    btn.addEventListener('click', send);
    ta.addEventListener('input', fit);
    ta.addEventListener('keydown', function(e){ if(e.key === 'Enter' && !e.shiftKey && !e.isComposing){ e.preventDefault(); send(); } });
  }
  window.MBChat = {esc: esc, bubbles: bubbles, toBottom: toBottom, atBottom: atBottom, composer: composer, clock: clock};
})();
