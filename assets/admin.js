'use strict';
document.querySelectorAll('[data-server-image]').forEach(input=>{
 let objectUrl;const field=input.closest('.profile-image-field'),preview=field.querySelector('[data-server-preview]'),empty=field.querySelector('[data-server-empty]'),status=field.querySelector('[data-server-image-status]');const original=preview.getAttribute('src');
 const show=src=>{preview.hidden=!src;empty.hidden=!!src;if(src)preview.src=src;else preview.removeAttribute('src');};
 preview.addEventListener('load',()=>{preview.hidden=false;empty.hidden=true;status.textContent='Prévia da imagem do servidor';});
 preview.addEventListener('error',()=>{preview.hidden=true;empty.hidden=false;status.textContent='Não foi possível carregar esta imagem. Escolha outro arquivo ou confira a URL.';});
 if(original&&preview.complete&&preview.naturalWidth===0){preview.hidden=true;empty.hidden=false;status.textContent='Imagem indisponível. Escolha outro arquivo ou confira a URL.';}
 input.addEventListener('change',()=>{
  if(objectUrl)URL.revokeObjectURL(objectUrl);objectUrl=null;input.setCustomValidity('');const file=input.files[0];
  if(!file){show(original);return;}
  if(file.size>2*1024*1024||!['image/png','image/jpeg','image/webp'].includes(file.type)){input.setCustomValidity('Escolha PNG, JPG ou WebP de até 2 MB.');input.reportValidity();return;}
  objectUrl=URL.createObjectURL(file);show(objectUrl);
 });
});
document.querySelectorAll('[data-asset]').forEach(input => {
 let objectUrl;
 input.addEventListener('change', () => {
  if(objectUrl) URL.revokeObjectURL(objectUrl);
  const file=input.files[0]; if(!file) return;
  if(file.size>5*1024*1024 || !['image/png','image/jpeg','image/webp'].includes(file.type)) {
   input.setCustomValidity('Escolha PNG, JPG ou WebP de até 5 MB.'); input.reportValidity(); return;
  }
  input.setCustomValidity('');objectUrl=URL.createObjectURL(file);
  document.querySelector('[data-preview="'+input.dataset.asset+'"]').src=objectUrl;
 });
});
const phone=document.getElementById('support-phone');
if(phone){let timer;phone.addEventListener('input',()=>{clearTimeout(timer);timer=setTimeout(()=>{
 const value=phone.value.trim(),digits=value.replace(/\D/g,''),valid=/^\+?[0-9 ()-]+$/.test(value)&&/^[1-9][0-9]{9,14}$/.test(digits);
 const qr=document.getElementById('support-qr');qr.hidden=!valid;document.getElementById('qr-empty').hidden=valid;
 document.getElementById('qr-status').textContent=valid?'Prévia: +'+digits+' · Salve para aplicar no app.':'Informe o telefone com código do país e DDD.';
 if(valid)qr.src=qr.dataset.qrUrl+'?phone='+encodeURIComponent(digits);
},300);});}


const connectionCode=document.getElementById('connection-code');
if(connectionCode){
 const toggle=document.getElementById('connection-toggle');
 const copy=document.getElementById('connection-copy');
 const feedback=document.getElementById('connection-feedback');
 const showCode=show=>{connectionCode.hidden=!show;toggle.setAttribute('aria-expanded',String(show));toggle.textContent=show?'Ocultar código':'Mostrar código';};
 toggle.addEventListener('click',()=>showCode(connectionCode.hidden));
 copy.addEventListener('click',async()=>{
  copy.disabled=true;
  try{
   if(!navigator.clipboard||!navigator.clipboard.writeText)throw new Error('clipboard unavailable');
   await navigator.clipboard.writeText(connectionCode.value);
   feedback.textContent='Código copiado!';
  }catch(error){
   showCode(true);connectionCode.focus();connectionCode.select();
   feedback.textContent='Selecione Copiar no menu do texto ou pressione Ctrl+C para copiar o código.';
  }finally{copy.disabled=false;}
 });
}
