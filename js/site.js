// Zajednički skript za podstranice (projekti)
(function(){
  var b=document.getElementById('burger'),m=document.getElementById('menu');
  if(b&&m){
    b.addEventListener('click',function(){var o=m.classList.toggle('open');b.setAttribute('aria-expanded',o)});
    m.addEventListener('click',function(e){if(e.target.tagName==='A'){m.classList.remove('open');b.setAttribute('aria-expanded','false')}});
  }
})();
if ('serviceWorker' in navigator) {
  window.addEventListener('load', function(){ navigator.serviceWorker.register('sw.js'); });
}
(function(){
  var deferred, btn = document.getElementById('install');
  if(!btn) return;
  window.addEventListener('beforeinstallprompt', function(e){ e.preventDefault(); deferred = e; btn.hidden = false; });
  btn.addEventListener('click', function(){
    if (!deferred) return;
    btn.hidden = true; deferred.prompt();
    deferred.userChoice.finally(function(){ deferred = null; });
  });
  window.addEventListener('appinstalled', function(){ btn.hidden = true; });
})();
