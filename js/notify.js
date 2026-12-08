/* Notification bell, shared by the shop, customer dashboard and admin dashboard.
   Adds a bell next to the theme toggle for logged-in people, polls api/notifications.php,
   and lets each page react through window.MBNotify (onUpdate) and the "mb:notify" event. */
(function(){
  "use strict";
  var POLL_MS = 15000;
  var state = {list:[], unread:0, messages:0, first:true, maxId:0};
  var subs = [];
  var bell, panel, badge, timer, open = false;

  function esc(v){ return String(v).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
  function ago(ts){
    var s = Math.max(0, Math.floor(Date.now()/1000) - ts);
    if(s < 45) return 'just now';
    if(s < 3600) return Math.round(s/60) + 'm ago';
    if(s < 86400) return Math.round(s/3600) + 'h ago';
    if(s < 86400*7) return Math.round(s/86400) + 'd ago';
    return new Date(ts*1000).toLocaleDateString('en-PH', {month:'short', day:'numeric'});
  }
  var ICONS = {
    message:'<path d="M4 5h16v11H9l-5 4z"/>',
    order:'<path d="M3 7l9-4 9 4v10l-9 4-9-4z"/><path d="M3 7l9 4 9-4M12 11v10"/>',
    pay:'<rect x="3" y="6" width="18" height="12" rx="2"/><path d="M3 10h18"/>',
    cancel:'<circle cx="12" cy="12" r="9"/><path d="M9 9l6 6M15 9l-6 6"/>',
    done:'<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>',
    ship:'<path d="M3 7h11v9H3zM14 10h4l3 3v3h-7"/><circle cx="7" cy="17.5" r="1.5"/><circle cx="17" cy="17.5" r="1.5"/>'
  };
  function iconFor(t){
    if(t === 'message') return 'message';
    if(t.indexOf('payment') === 0 || t === 'order_paid') return 'pay';
    if(t === 'order_cancelled') return 'cancel';
    if(t === 'order_completed' || t === 'order_received') return 'done';
    if(t === 'order_shipped') return 'ship';
    return 'order';
  }

  function css(){
    var s = document.createElement('style');
    s.textContent =
      '.mb-bell{position:relative;flex:none;}'+
      '.mb-bell-btn{background:none;border:1px solid var(--line);border-radius:8px;width:34px;height:34px;display:flex;align-items:center;justify-content:center;color:var(--muted);cursor:pointer;padding:0;transition:border-color .15s ease,color .15s ease;}'+
      '.mb-bell-btn:hover,.mb-bell-btn[aria-expanded="true"]{border-color:var(--brand);color:var(--brand);}'+
      '.mb-bell-btn svg{width:17px;height:17px;stroke:currentColor;fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round;}'+
      '.mb-bell-dot{position:absolute;top:-6px;right:-6px;min-width:18px;height:18px;padding:0 5px;border-radius:9px;background:var(--accent);color:#12211F;font:700 11px/18px var(--font-body,system-ui);text-align:center;pointer-events:none;box-shadow:0 0 0 2px var(--surface,#fff);}'+
      '.mb-bell-dot[hidden]{display:none;}'+
      '.mb-panel{position:absolute;right:0;top:calc(100% + 10px);width:370px;max-width:calc(100vw - 24px);background:var(--surface);color:var(--ink);border:1px solid var(--line);border-radius:14px;box-shadow:0 24px 48px -20px rgba(0,0,0,.45);z-index:200;display:none;overflow:hidden;font-family:var(--font-body,system-ui);}'+
      '.mb-panel.open{display:block;}'+
      '.mb-p-head{display:flex;align-items:center;justify-content:space-between;padding:14px 16px;border-bottom:1px solid var(--line);}'+
      '.mb-p-head b{font:800 15px var(--font-display,inherit);}'+
      '.mb-p-head button{background:none;border:0;color:var(--brand);font:600 12.5px var(--font-body,inherit);cursor:pointer;padding:4px;}'+
      '.mb-p-head button:disabled{color:var(--muted);cursor:default;}'+
      '.mb-p-list{max-height:min(440px,70vh);overflow-y:auto;}'+
      '.mb-n{display:flex;gap:12px;width:100%;text-align:left;background:none;border:0;border-bottom:1px solid var(--line);padding:12px 16px;color:inherit;cursor:pointer;font:inherit;}'+
      '.mb-n:last-child{border-bottom:0;}'+
      '.mb-n:hover{background:color-mix(in srgb,var(--brand) 6%,transparent);}'+
      '.mb-n.unread{background:color-mix(in srgb,var(--brand) 9%,transparent);}'+
      '.mb-n-ico{flex:none;width:34px;height:34px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:color-mix(in srgb,var(--brand) 12%,transparent);color:var(--brand);}'+
      '.mb-n-ico svg{width:17px;height:17px;stroke:currentColor;fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round;}'+
      '.mb-n.t-order_cancelled .mb-n-ico{background:color-mix(in srgb,var(--danger,#C1442E) 14%,transparent);color:var(--danger,#C1442E);}'+
      '.mb-n.t-order_completed .mb-n-ico,.mb-n.t-order_received .mb-n-ico,.mb-n.t-payment_paid .mb-n-ico,.mb-n.t-order_paid .mb-n-ico{background:color-mix(in srgb,var(--green,#2E8B57) 16%,transparent);color:var(--green,#2E8B57);}'+
      '.mb-n.t-message .mb-n-ico{background:color-mix(in srgb,var(--accent) 16%,transparent);color:var(--accent);}'+
      '.mb-n-main{min-width:0;flex:1;}'+
      '.mb-n-title{font-weight:700;font-size:13.5px;line-height:1.35;display:flex;gap:8px;justify-content:space-between;}'+
      '.mb-n-title span{min-width:0;overflow-wrap:anywhere;}'+
      '.mb-n-title i{flex:none;width:8px;height:8px;border-radius:50%;background:var(--accent);margin-top:5px;}'+
      '.mb-n-body{color:var(--muted);font-size:12.5px;margin-top:2px;line-height:1.4;overflow-wrap:anywhere;}'+
      '.mb-n-time{color:var(--muted);font-size:11.5px;margin-top:4px;}'+
      '.mb-p-empty{padding:36px 20px;text-align:center;color:var(--muted);font-size:13.5px;}'+
      '@media (max-width:560px){.mb-panel{position:fixed;left:12px;right:12px;top:64px;width:auto;max-width:none;}}';
    document.head.appendChild(s);
  }

  function build(){
    var anchor = document.getElementById('themeToggle');
    if(!anchor || !anchor.parentNode) return false;
    css();
    bell = document.createElement('div');
    bell.className = 'mb-bell';
    bell.innerHTML =
      '<button type="button" class="mb-bell-btn" id="mbBellBtn" aria-label="Notifications" aria-haspopup="true" aria-expanded="false">'+
        '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9a6 6 0 0 1 12 0c0 6 2.5 7.5 2.5 7.5h-17S6 15 6 9z"/><path d="M10 20a2 2 0 0 0 4 0"/></svg></button>'+
      '<span class="mb-bell-dot" id="mbBellDot" hidden></span>'+
      '<div class="mb-panel" id="mbPanel" role="dialog" aria-label="Notifications">'+
        '<div class="mb-p-head"><b>Notifications</b><button type="button" id="mbReadAll">Mark all as read</button></div>'+
        '<div class="mb-p-list" id="mbList"></div></div>';
    anchor.parentNode.insertBefore(bell, anchor.parentNode.querySelector('.mbw-hbtn') || anchor);   // bell, then messages icon, then theme toggle
    panel = bell.querySelector('#mbPanel'); badge = bell.querySelector('#mbBellDot');
    var btn = bell.querySelector('#mbBellBtn');
    btn.addEventListener('click', function(e){ e.stopPropagation(); toggle(!open); });
    document.addEventListener('click', function(e){ if(open && !bell.contains(e.target)) toggle(false); });
    document.addEventListener('keydown', function(e){ if(e.key === 'Escape' && open){ toggle(false); btn.focus(); } });
    bell.querySelector('#mbReadAll').addEventListener('click', function(){
      call('PUT', {all:true}).then(function(){ state.list.forEach(function(n){ n.is_read = true; }); state.unread = 0; paint(); });
    });
    bell.querySelector('#mbList').addEventListener('click', function(e){
      var el = e.target.closest('[data-id]'); if(!el) return;
      var n = state.list.filter(function(x){ return String(x.id) === el.getAttribute('data-id'); })[0]; if(!n) return;
      if(!n.is_read){ n.is_read = true; state.unread = Math.max(0, state.unread - 1); paint(); call('PUT', {id:n.id}); }
      toggle(false);
      go(n.link);
    });
    return true;
  }

  function go(link){
    if(!link) return;
    var i = link.indexOf('#'), file = i < 0 ? link : link.slice(0, i), hash = i < 0 ? '' : link.slice(i);
    var here = location.pathname.split('/').pop() || 'index.html';
    if(file === here){ if(hash && location.hash !== hash){ location.hash = hash; } else { window.dispatchEvent(new HashChangeEvent('hashchange')); } }
    else location.href = link;
  }
  function toggle(v){
    open = v; panel.classList.toggle('open', v);
    bell.querySelector('#mbBellBtn').setAttribute('aria-expanded', v ? 'true' : 'false');
    if(v) refresh();
  }
  function call(method, body){
    var o = {method:method, credentials:'include'};
    if(body){ o.headers = {'Content-Type':'application/json'}; o.body = JSON.stringify(body); }
    return fetch('api/notifications.php', o).then(function(r){ if(!r.ok) throw new Error('x'); return r.json(); });
  }
  function paint(){
    if(!bell) return;
    badge.hidden = !state.unread;
    badge.textContent = state.unread > 99 ? '99+' : state.unread;
    bell.querySelector('#mbBellBtn').setAttribute('aria-label', 'Notifications' + (state.unread ? ' (' + state.unread + ' unread)' : ''));
    bell.querySelector('#mbReadAll').disabled = !state.unread;
    var el = bell.querySelector('#mbList');
    el.innerHTML = state.list.length ? state.list.map(function(n){
      return '<button type="button" class="mb-n t-'+esc(n.type)+(n.is_read?'':' unread')+'" data-id="'+n.id+'">'+
        '<span class="mb-n-ico"><svg viewBox="0 0 24 24" aria-hidden="true">'+ICONS[iconFor(n.type)]+'</svg></span>'+
        '<span class="mb-n-main"><span class="mb-n-title"><span>'+esc(n.title)+'</span>'+(n.is_read?'':'<i aria-hidden="true"></i>')+'</span>'+
        (n.body ? '<span class="mb-n-body" style="display:block">'+esc(n.body)+'</span>' : '')+
        '<span class="mb-n-time" style="display:block">'+ago(n.ts)+'</span></span></button>';
    }).join('') : '<div class="mb-p-empty">Nothing yet. Order updates and replies from the shop will show up here.</div>';
  }

  function refresh(){
    return call('GET').then(function(d){
      var fresh = (d.notifications || []).filter(function(n){ return !n.is_read && n.id > state.maxId; });
      var top = (d.notifications || []).reduce(function(m, n){ return Math.max(m, n.id); }, 0);
      state.list = d.notifications || []; state.unread = d.unread || 0; state.messages = d.messages_unread || 0;
      // A refreshed message notice keeps its id, so also treat "unread went up" as new.
      var wasFirst = state.first; state.first = false;
      if(!wasFirst && fresh.length){ window.dispatchEvent(new CustomEvent('mb:notify', {detail:fresh[0]})); }
      state.maxId = Math.max(state.maxId, top);
      paint();
      subs.forEach(function(f){ try{ f(d); }catch(e){} });
      return d;
    }).catch(function(){ /* guest, offline or logged out: stay quiet */ });
  }
  function schedule(){
    clearTimeout(timer);
    timer = setTimeout(function(){ if(!document.hidden) refresh().then(schedule); else schedule(); }, POLL_MS);
  }

  window.MBNotify = {
    onUpdate: function(f){ subs.push(f); if(!state.first) f({notifications:state.list, unread:state.unread, messages_unread:state.messages}); },
    refresh: refresh,
    ago: ago, esc: esc
  };

  function start(){
    // Only show the bell to people who are logged in.
    fetch('api/notifications.php', {credentials:'include', cache:'no-store'}).then(function(r){
      if(!r.ok) return;
      if(!build()) return;
      refresh().then(schedule);
      document.addEventListener('visibilitychange', function(){ if(!document.hidden) refresh(); });
    }).catch(function(){});
  }
  if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
