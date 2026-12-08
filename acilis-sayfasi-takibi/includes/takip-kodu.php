<?php
/**
 * Sitede çalışan takip kodu.
 *
 * - Sayfa yüklendikten sonra çalışır, sayfada hiçbir öğeyi değiştirmez.
 * - Çerez yazmaz. Ziyaret bilgisi yalnızca o sekmenin sessionStorage alanındadır.
 * - Kaynak: 0 site içi, 1 Google organik, 2 Google Ads, 3 doğrudan, 4 diğer.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return <<<'JS'
(function(){try{
var A=__AYAR__,w=window,d=document,n=navigator,K='ast_ziyaret',YARIM=18e5,GUN=432e5;
if(n.webdriver||!n.sendBeacon||!w.URLSearchParams||new RegExp(A.r,'i').test((n.userAgent||'').replace(/cubot/ig,'')))return;
var bellek=null,no=0,gorunur=0,basladi=false,yuklendi=false;
function oku(){try{return JSON.parse(w.sessionStorage.getItem(K))||bellek}catch(e){return bellek}}
function yaz(s){bellek=s;try{w.sessionStorage.setItem(K,JSON.stringify(s))}catch(e){}}
function gonder(s,ek){
var v=new URLSearchParams(),x;
v.set('y',s.y);v.set('p',s.p);v.set('i',s.i);v.set('k',s.k);
v.set('a',Math.max(0,Math.floor((Date.now()-s.b)/1000)));
for(x in ek)v.set(x,ek[x]);
try{n.sendBeacon(A.u,v)}catch(e){}
}
function kaynak(){
var r=d.referrer||'',h='',q=new URLSearchParams(w.location.search),
us=(q.get('utm_source')||'').toLowerCase(),um=(q.get('utm_medium')||'').toLowerCase();
try{h=new URL(r).hostname.toLowerCase().replace(/^www\./,'')}catch(e){}
if(h&&h===w.location.hostname.toLowerCase().replace(/^www\./,''))return 0;
if(q.get('gclid')||q.get('gbraid')||q.get('wbraid')||q.get('gad_source')||(/^(google|adwords|googleads)$/.test(us)&&/^(cpc|ppc|paid.*)$/.test(um)))return 2;
if(/^google\.[a-z]{2,3}(\.[a-z]{2})?$/.test(h)||r.indexOf('android-app://com.google.android.googlequicksearchbox')===0||(us==='google'&&um==='organic'))return 1;
return us||r?4:3;
}
function gezinme(){try{return w.performance.getEntriesByType('navigation')[0].type}catch(e){return ''}}
function sayfa(geri){
var s=oku(),z=Date.now(),k=kaynak(),t=geri?'back_forward':gezinme(),
donus=t==='reload'||t==='back_forward',aktif=s&&z-s.z<YARIM;
if(s&&z-s.b<GUN&&(k===0||(aktif&&(donus||(k!==1&&k!==2))))){
no=s.b;s.z=z;
if(s.son!==A.y){s.v++;s.son=A.y;yaz(s);gonder(s,{g:1,c:s.v===2?1:0})}else yaz(s);
return;
}
if(k===0){no=0;return}
if(s&&donus)k=3;
s={y:A.y,p:A.p,i:A.i,k:k,b:z,z:z,v:1,ms:0,sn:0,son:A.y};
no=z;yaz(s);gonder(s,{b:1});
}
function ilk(){if(basladi||!gorunur)return;basladi=true;sayfa(false)}
function gor(){
if(d.prerendering||d.visibilityState!=='visible'||gorunur)return;
gorunur=Date.now();if(yuklendi)ilk();
}
function gizle(){
if(!gorunur)return;
ilk();
var z=Date.now(),fark=Math.max(0,z-gorunur),s=oku(),sn,ek;
gorunur=0;
if(!no||!s||s.b!==no||z-s.b>GUN)return;
s.ms=Math.min(YARIM,s.ms+fark);s.z=z;
sn=Math.floor(s.ms/1000);ek=sn-s.sn;s.sn=sn;yaz(s);
if(ek>0)gonder(s,{s:ek});
}
d.addEventListener('visibilitychange',function(){if(d.visibilityState==='visible')gor();else gizle()});
d.addEventListener('prerenderingchange',gor);
w.addEventListener('pagehide',gizle);
w.addEventListener('pageshow',function(e){if(e.persisted){gorunur=0;basladi=true;sayfa(true);gor()}});
function hazir(){setTimeout(function(){yuklendi=true;ilk()},0)}
if(d.readyState==='complete')hazir();else w.addEventListener('load',hazir);
gor();
}catch(e){}})();
JS;
