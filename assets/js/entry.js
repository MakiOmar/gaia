(()=>{
const $=s=>document.querySelector(s),all=s=>[...document.querySelectorAll(s)],form=$('#entry'),sections=all('#entry section'),steps=['Organization','Contact','Award entry','Assessment','Review & payment'],key='ggaia.local.2027.v2',fields=all('#entry [name]'),el=n=>form.elements.namedItem(n),cat=c=>entryCategories.find(([s])=>s===c),names=fields.map(x=>x.name),labels=Object.fromEntries(fields.map(x=>[x.name,x.parentNode.firstChild.textContent])),catName=c=>cat(c)?.[1]||'',catRoute=c=>cat(c)?.[2]||'',esc=v=>String(v??'').replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;')
const draftId=()=>crypto.randomUUID().slice(0,8).toUpperCase()
const serverPeriod=()=>{
 const d=window.ggaiaEntry||{}
 const served=d.isEarly?'early':'standard'
 if(!d.earlyDeadline)return served
 const end=Date.parse(d.earlyDeadline+'T23:59:59Z')
 if(isNaN(end))return served
 // The server's answer stands. The device clock only decides inside the last hour
 // before the deadline, where a page opened before midnight is likelier than a
 // device whose clock is wrong by more than an hour.
 const delta=end-Date.now()
 return Math.abs(delta)<=3600000?(delta>=0?'early':'standard'):served
}
const fresh=()=>({version:'GGAIA2027-2',id:'APP-'+crypto.randomUUID().slice(0,8).toUpperCase(),common:{},projects:[{ref:draftId()}],index:0,step:0,period:serverPeriod()})
let data=fresh(),files=[],logo,step=0,active=0
const syncFiles=()=>{window.ggaiaEntryFiles=files.slice()}
const current=()=>data.projects[active],shared=x=>sections[0].contains(x)||sections[1].contains(x),store=x=>shared(x)?data.common:current()
syncFiles()
function valid(d){
 return d?.version==='GGAIA2027-2'&&/^APP-[A-F0-9]{8}$/.test(d.id)&&Array.isArray(d.projects)&&d.projects.length>0&&[d.common,...d.projects].every(o=>o&&typeof o==='object'&&!Array.isArray(o)&&Object.entries(o).every(([k,v])=>k==='ref'?/^[A-F0-9]{8}$/.test(v):(names.includes(k)||k==='evidence')?typeof v==='string':k==='report'&&typeof v==='boolean'))&&Number.isInteger(d.index)&&d.index>=0&&d.index<d.projects.length&&Number.isInteger(d.step)&&d.step>=0&&d.step<5&&['early','standard'].includes(d.period)&&(d.newsletter===undefined||typeof d.newsletter==='boolean')
}
function persist(){
 data.index=active;data.step=step
 try{localStorage.setItem(key,JSON.stringify(data));$('#saved').textContent='Autosaved in this browser'}catch{$('#saved').textContent='Autosave unavailable. Download a draft.'}
}
function categories(){
 const c=el('category');c.replaceChildren(new Option('Select category',''))
 entryCategories.forEach(([slug,title,routeLabel])=>{if(routeLabel===el('route').value)c.add(new Option(title,slug))})
 c.value=current().category||''
}
function attach(input,file){
 input.value=''
 if(file){const dt=new DataTransfer();dt.items.add(file);input.files=dt.files}
}
function populate(){
 for(const x of fields){x.value=store(x)[x.name]||'';x.setCustomValidity('')}
 categories();attach($('#pdf'),files[active]);attach($('#logo'),logo)
 data.period=serverPeriod();$('#period').value=data.period;$('#ref').textContent=data.id+' · Application reference'
 tally()
}
function tally(){
 let sum=0
 for(const a of all('[data-limit]')){
 const n=a.value.trim().split(/\s+/).filter(Boolean).length,limit=+a.dataset.limit
 if(a.name!=='summary')sum+=n
 a.nextElementSibling.textContent=n+' / '+limit+' words'+(n>limit?' · Remove '+(n-limit):'')
 a.setCustomValidity(n>limit?'Shorten your answer to '+limit+' words.':'')
 a.setAttribute('aria-invalid',String(n>limit))
 }
 $('#total').textContent=sum+' / 750 assessment words'
}
function choices(){
 const select=$('#which');select.replaceChildren()
 data.projects.forEach((p,i)=>select.add(new Option((i+1)+'. '+(p.project||'Untitled project'),i)))
 select.value=active;$('#remove').hidden=data.projects.length<2
}
function resetConsent(){
 $('#truth').checked=$('#terms').checked=false
}
// data.newsletter exists only once the applicant has toggled the box, so it also records selectedBy.
function syncNewsletter(){
 const nl=$('#newsletter');if(!nl)return
 const chosen=typeof data.newsletter==='boolean'
 nl.checked=chosen?data.newsletter:true;nl.dataset.selectedBy=chosen?'applicant':'default'
}
function show(n,scroll=true){
 step=n
 sections.forEach((s,i)=>s.hidden=i!==step)
 $('#steps').innerHTML=steps.map((v,i)=>'<button '+(i===step?'aria-current="step"':'')+' data-go="'+i+'"><span>0'+(i+1)+'</span> '+v+'</button>').join('')
 $('#meter').value=n+1;$('#progressLabel').textContent='Step '+(n+1)+' of 5 · '+(n+1)*20+'%';$('#back').hidden=!step;$('#next').hidden=n===4
 $('#next').textContent=n===3?'Review application →':'Continue →'
 $('#switcher').hidden=n<2;$('#which').disabled=n===4&&data.projects.length===1
 $('#error').textContent='';choices()
 if(step===4)review()
 if(scroll)$('#steps').scrollIntoView({block:'start'})
}
const cash=n=>'$'+n.toLocaleString('en-US')
function fee(k,d){const f=(window.ggaiaEntry&&window.ggaiaEntry.fees)||{};const v=Number(f[k]);return Number.isFinite(v)&&v>0?v:d}
function fees(){const EARLY=fee('early',549),STANDARD=fee('standard',599),ADD=fee('additional',499),PKG=fee('package',1499),REPORT=fee('feedback',299)
 const n=data.projects.length,early=data.period==='early',reports=data.projects.filter(p=>p.report).length
 const price=n>=3?PKG+(n-3)*ADD:(early?EARLY:STANDARD)+(n-1)*ADD
 const parts=n>=3?[['Three-project package',PKG]]:[[early?'Early entry':'Standard entry',early?EARLY:STANDARD]]
 const extra=n-(n>=3?3:1)
 if(extra)parts.push([extra+' additional × $'+ADD,extra*ADD])
 if(reports)parts.push([reports+' feedback report(s) × $'+REPORT,reports*REPORT])
 parts.push(['Estimated total',price+reports*REPORT])
 $('#feesCalc').innerHTML=parts.map(([a,b])=>'<div><span>'+a+'</span><strong>'+cash(b)+'</strong></div>').join('')
 return parts.map(([a,b])=>a+' '+cash(b)).join('\n')
}
function pairs(i,j){
 const o=i<2?data.common:data.projects[j]
 const a=fields.filter(x=>sections[i].contains(x)).map(x=>[labels[x.name],x.name==='category'?catName(o.category):o[x.name]])
 if(i===0)a.push(['Logo',logo?.name])
 if(i===3)a.push(['Evidence PDF',files[j]?.name])
 return a
}
function review(){
 let content=''
 function part(i,j){
 content+='<div class="review"><button type="button" data-edit="'+i+'" data-index="'+j+'">Edit '+steps[i]+'</button><h3>'+(i===2?'Project '+(j+1)+' · APP-'+esc(data.projects[j].ref):steps[i])+'</h3><dl>'+pairs(i,j).filter(p=>p[1]).map(([l,v])=>'<dt>'+esc(l)+'</dt><dd>'+esc(v)+'</dd>').join('')+'</dl></div>'
 }
 part(0,0);part(1,0)
 data.projects.forEach((p,j)=>{part(2,j);part(3,j);content+='<label class="agree"><input type="checkbox" data-report="'+j+'" '+(p.report?'checked':'')+'>Add a feedback report for project '+(j+1)+' · $'+fee('feedback',299)+' (optional)</label>'})
 data.period=serverPeriod();$('#period').value=data.period;persist();$('#review').innerHTML=content;fees();readiness()
}
function readiness(){
 $('#ready').textContent=$('#truth').checked&&$('#terms').checked?'Review complete. Check your answers, then submit your entry.':'Confirm both statements to continue.'
}
function validate(i){
 tally()
 const phone=el('phone')
 phone.setCustomValidity(phone.value&&!/^\+[1-9]\d{6,14}$/.test(phone.value.replace(/[\s().-]/g,''))?'Enter a phone number starting with + and the country code.':'')
 if(i===3&&!files[active]){
  show(3);$('#error').textContent='Attach one evidence PDF (maximum 30 MB). You may include external links in the PDF if needed.'
  $('#pdf').focus();$('#pdf').reportValidity();return false
 }
 const project=el('project')
 project.setCustomValidity(project.value.trim()&&data.projects.some((p,j)=>j!==active&&p.project?.trim().toLowerCase()===project.value.trim().toLowerCase())?'Use a distinct project name.':'')
 for(const x of fields.filter(x=>sections[i].contains(x))){
 if(x.required&&!x.value.trim())x.setCustomValidity('Complete this field.')
 if(!x.checkValidity()){
 show(i);$('#error').textContent=labels[x.name]+' · '+x.validationMessage;x.focus();x.reportValidity();return false
 }
 }
 return true
}
function jump(i){
 if(i===4){
 const old=active
 for(let j=0;j<data.projects.length;j++){
 active=j;populate()
 for(let s=0;s<4;s++)if(!validate(s))return
 }
 active=old;populate()
 }
 show(i);persist()
}
function changeProject(j){active=j;populate();show(2);persist()}
$('#steps').onclick=e=>{const b=e.target.closest('[data-go]');if(b)jump(+b.dataset.go)}
$('#which').onchange=e=>changeProject(+e.target.value)
$('#add').onclick=()=>{if(data.projects.length>=10){$('#error').textContent='This entry already has the maximum of 10 projects.';return}resetConsent();data.projects.push({ref:draftId()});changeProject(data.projects.length-1);syncFiles()}
$('#remove').onclick=()=>{if(data.projects.length>1&&confirm('Remove this project from the draft?')){data.projects.splice(active,1);files.splice(active,1);resetConsent();changeProject(0);syncFiles()}}
$('#back').onclick=()=>jump(step-1)
$('#next').onclick=()=>{if(validate(step))jump(step+1)}
$('#review').onclick=e=>{const b=e.target.closest('[data-edit]');if(b){active=+b.dataset.index;populate();jump(+b.dataset.edit)}}
form.onsubmit=e=>e.preventDefault()
form.oninput=e=>{
 const x=e.target
 if(!x.name)return
 store(x)[x.name]=x.value;x.setCustomValidity('');resetConsent()
 if(x.name==='route'){current().category='';categories();el('category').setCustomValidity('')}
 if(x.name==='project')choices()
 $('#error').textContent='';tally();persist()
}
form.onchange=e=>{
 const x=e.target
 if(x.type==='file'){
 const f=x.files[0],pdf=x.id==='pdf'
 if(f&&(f.size>30*1024*1024||!f.size||!(pdf?[/\.pdf$/i]:[/\.(png|jpg|jpeg|webp)$/i])[0].test(f.name))){
 x.value='';$('#error').textContent='Select a valid '+(pdf?'PDF':'image')+' up to 30 MB.'
 }else $('#error').textContent=''
 if(pdf){files[active]=x.files[0];syncFiles()}else logo=x.files[0]
 resetConsent()
 }
 if(x.hasAttribute('data-report')){
 data.projects[+x.dataset.report].report=x.checked
 resetConsent();fees();persist()
 }
 if(x.id==='newsletter'){
 data.newsletter=x.checked;x.dataset.selectedBy='applicant';persist()
 }
 readiness()
}
function download(text,ext){
 const a=document.createElement('a')
 a.href=URL.createObjectURL(new Blob([text],{type:ext==='json'?'application/json':'text/plain;charset=utf-8'}))
 a.download='GGAIA-2027-'+data.id+'.'+ext;a.click();setTimeout(()=>URL.revokeObjectURL(a.href),2000)
}
$('#save').onclick=()=>{persist();download(JSON.stringify(data,null,2),'json');$('#notice').textContent='Editable draft download requested. Reopen the JSON using Open draft. Reattach files when you return.'}
$('#download').onclick=()=>{
 const section=(i,j)=>steps[i]+'\n'+pairs(i,j).map(([l,v])=>l+': '+(v||'')).join('\n')
 download(['GGAIA 2027 · '+data.id+' · Not submitted',section(0,0),section(1,0),...data.projects.map((p,j)=>'Project '+(j+1)+' · APP-'+p.ref+'\n'+section(2,j)+'\n'+section(3,j)+'\nFeedback report: '+(p.report?'Yes':'No')),fees(),'Files not included. No payment made.'].join('\n\n'),'txt')
}
$('#restore').onclick=()=>$('#source').click()
function restore(d){
 if(!valid(d))throw Error()
 const legacy=d.projects.some(p=>p.evidence);data=d;data.projects.forEach(p=>p.ref ||=draftId());active=d.index;files=[];logo=null;syncFiles();resetConsent();syncNewsletter();populate();show(Math.min(d.step,3),false)
 $('#notice').textContent=legacy?'Draft restored. Move previous links into the PDF before attaching it. Original links are preserved in the editable draft download.':'Draft restored on this device. Review your answers and reattach any files before continuing.'
}
$('#source').onchange=async e=>{
 const f=e.target.files[0];if(!f)return
 try{
 if(f.size>5000000)throw Error()
 let d=JSON.parse(await f.text())
 if(d.version==='GGAIA2027'&&d.fields){
 const old=d.fields;d=fresh();d.common.organization=old.organization||''
 for(const k of ['category','project','summary','evidence','answer0','answer1','answer2','answer3','answer4'])d.projects[0][k]=old[k]||''
 d.projects[0].route=catRoute(old.category)
 }
 if(!valid(d))throw Error()
 if(confirm('Replace this draft with the selected file?')){restore(d);persist()}
 }catch{$('#notice').textContent='Please choose a valid 2027 draft JSON file.'}
 e.target.value=''
}
$('#clear').onclick=()=>{if(confirm('Clear all projects and contact details saved in this browser?')){localStorage.removeItem(key);restore(fresh());$('#notice').textContent='Draft cleared.'}}
syncNewsletter()
try{const d=localStorage.getItem(key);if(d)restore(JSON.parse(d))}catch{$('#notice').textContent='Could not restore saved data. Use Open draft to load a copy.'}
const slug=new URLSearchParams(location.search).get('category'),found=cat(slug)
if(found&&(!current().category||current().category===slug||confirm('Change the category for the current project?'))){current().route=found[2];current().category=slug;persist()}
window.addEventListener('ggaia:entry-submitted',()=>{
 data.id='APP-'+crypto.randomUUID().slice(0,8).toUpperCase()
 persist()
 $('#ref').textContent=data.id+' · Application reference'
})
populate();show(Math.min(data.step,3),false)
})()
