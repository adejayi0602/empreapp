(function(){
  var feed=document.getElementById('cmFeed'); if(!feed) return;
  var ch=feed.getAttribute('data-ch'), busy=false;
  function toast(m){var t=document.createElement('div');t.className='cm-toast';t.textContent=m;document.body.appendChild(t);setTimeout(function(){t.classList.add('x');setTimeout(function(){t.remove()},400)},3500)}
  function refresh(force){
    if(busy&&!force) return;
    fetch('community.php?ch='+ch+'&frag=1',{credentials:'same-origin',headers:{'X-Requested-With':'fetch'}}).then(function(r){return r.ok?r.text():null}).then(function(h){
      if(h===null||h===feed.getAttribute('data-h')) return; feed.innerHTML=h; feed.setAttribute('data-h',h);
    }).catch(function(){});
  }
  feed.setAttribute('data-h',feed.innerHTML);
  function userIsBusy(){
    var a=document.activeElement; if(a&&a.tagName==='TEXTAREA'&&a.value) return true;
    var open=feed.querySelector('.cm-replyform:not([hidden])'); if(open) return true;
    var main=document.querySelector('.cm-compose textarea'); return !!(main&&main.value&&document.activeElement===main);
  }
  setInterval(function(){ if(document.hidden||userIsBusy()) return; refresh(); },10000);
  function send(form,done){
    if(form.getAttribute('data-confirm')&&!confirm(form.getAttribute('data-confirm'))) return;
    busy=true; var btn=form.querySelector('button:not([type=button])'); if(btn) btn.disabled=true;
    fetch(form.getAttribute('action')||location.href,{method:'POST',body:new FormData(form),credentials:'same-origin',headers:{'X-Requested-With':'fetch'}}).then(function(r){
      if(r.status===204||r.ok){ if(done) done(); busy=false; refresh(true); }
      else r.text().then(function(t){ busy=false; if(btn) btn.disabled=false; toast((t||'Something went wrong').slice(0,160)); });
    }).catch(function(){ busy=false; if(btn) btn.disabled=false; toast('Network problem. Please try again.'); });
  }
  document.addEventListener('submit',function(e){
    var f=e.target; if(!f.matches('.cm-f,.cm-compose,.cm-replyform')) return; e.preventDefault();
    send(f,function(){ if(f.matches('.cm-compose,.cm-replyform')){ f.reset(); var l=f.querySelector('.cm-file span'); if(l) l.textContent='Add image'; if(f.matches('.cm-replyform')) f.hidden=true; if(btn(f)) btn(f).disabled=false; } });
    function btn(x){return x.querySelector('button:not([type=button])')}
  });
  document.addEventListener('click',function(e){
    var r=e.target.closest('[data-reply]'); if(r){ var f=document.getElementById('rf'+r.getAttribute('data-reply')); if(f){ f.hidden=!f.hidden; if(!f.hidden) f.querySelector('textarea').focus(); } return; }
    var em=e.target.closest('[data-emo]'); if(em){ var ta=em.closest('.cm-compose').querySelector('textarea'); ta.value+=em.getAttribute('data-emo'); ta.focus(); return; }
    var m=e.target.closest('.cm-more'); if(m){ m.disabled=true; fetch('community.php?ch='+ch+'&frag=1&before='+m.getAttribute('data-before'),{credentials:'same-origin'}).then(function(r){return r.text()}).then(function(h){ var d=document.createElement('div'); d.innerHTML=h; m.replaceWith.apply(m,d.childNodes.length?Array.prototype.slice.call(d.childNodes):[document.createTextNode('')]); }); return; }
    if(e.target.closest('#cmDrawer')) document.getElementById('cmSide').classList.toggle('open');
  });
  document.addEventListener('change',function(e){ var i=e.target; if(i.matches('.cm-file input')){ i.parentNode.querySelector('span').textContent=i.files[0]?i.files[0].name.slice(0,24):'Add image'; } });
})();
