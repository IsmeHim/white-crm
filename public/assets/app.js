'use strict';
(() => {
  const $ = (s, root=document) => root.querySelector(s);
  const esc = value => String(value ?? '').replace(/[&<>"']/g, s=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[s]));
  const money = n => new Intl.NumberFormat('th-TH',{style:'currency',currency:'THB',maximumFractionDigits:2}).format(Number(n || 0)/100);
  const num = n => new Intl.NumberFormat('th-TH').format(Number(n||0));
  const dateDisplay = d => {if(!d)return '—'; const v=String(d);return /^\d{4}-\d\d-\d\d/.test(v)?v.slice(0,10):v;};
  const thMonthNames=['','ม.ค.','ก.พ.','มี.ค.','เม.ย.','พ.ค.','มิ.ย.','ก.ค.','ส.ค.','ก.ย.','ต.ค.','พ.ย.','ธ.ค.'];
  function formatMonthYearLabel(key){
    const parts=String(key||'').split('-');
    const m=parseInt(parts[1]||'0',10);
    const y=parseInt(parts[0]||'0',10);
    const mName=thMonthNames[m]||parts[1]||'';
    const bYear=y>0?String(y+543).slice(2):'';
    return `${mName} '${bYear}`;
  }
  let currentChartMode = 'amount';
  function buildTrendChart(byMonthObj, byMonthCountsObj={}, emptyMsg='ยังไม่มีรายการบริจาคที่ยืนยัน', mode=currentChartMode){
    let months=Object.entries(byMonthObj||{});
    if(!months.length)return{html:`<div class="empty">${esc(emptyMsg)}</div>`,totalSatang:0,totalCount:0,count:0};
    const totalSatang=months.reduce((acc,[,v])=>acc+(Number(v)||0),0);
    const totalCount=Object.values(byMonthCountsObj||{}).reduce((acc,v)=>acc+(Number(v)||0),0);
    const topAmount=Math.max(1,...months.map(x=>Number(x[1])||0));
    const topCount=Math.max(1,...months.map(x=>Number(byMonthCountsObj[x[0]]||0)));
    const maxBarPx=130;
    const html=months.map(([key,val])=>{
      const amt=Number(val)||0;
      const cnt=Number(byMonthCountsObj[key]||0);
      const label=formatMonthYearLabel(key);
      const rawH=mode==='count' ? Math.round((cnt/topCount)*maxBarPx) : Math.round((amt/topAmount)*maxBarPx);
      const bHeight=Math.min(140,Math.max(12,rawH));
      const primaryText=mode==='count' ? `${num(cnt)} รายการ` : `฿${num(Math.round(amt/100))}`;
      const subText=mode==='count' ? `฿${num(Math.round(amt/100))}` : (cnt>0?`${num(cnt)} รายการ` : '');
      const pctAmt=totalSatang>0?Math.round((amt/totalSatang)*100):0;
      const pctCnt=totalCount>0?Math.round((cnt/totalCount)*100):0;
      return `<div class="bar-col" data-month="${esc(key)}" title="เดือน ${esc(label)} | ยอดเงิน: ${money(amt)} (${pctAmt}%) | จำนวน: ${num(cnt)} รายการ (${pctCnt}%)"><span class="bar-value">${esc(primaryText)}</span><span class="bar-sub">${esc(subText)}</span><div class="bar bar-h-${bHeight}"></div><span class="bar-label">${esc(label)}</span></div>`;
    }).join('');
    return{html,totalSatang,totalCount,count:months.length};
  }
  const icons = {dashboard:'◫',wallboard:'▣',contacts:'♙',categories:'◇',campaigns:'▦',receivers:'☎',donations:'♥',hadeeya:'◈',stock_lots:'▤',inventory_moves:'⇄',delivery_companies:'▱',shipments:'▰',tasks:'☷',feedback:'☏',announcements:'◉',reports:'▥',users:'♟',audit:'◷',settings:'⚙'};
  const groups = [ ['ภาพรวม',['dashboard','wallboard','reports']], ['จัดการ CRM',['contacts','campaigns','categories','donations','receivers']], ['คลังและจัดส่ง',['hadeeya','stock_lots','inventory_moves','shipments','delivery_companies']], ['ติดตามและสื่อสาร',['tasks','feedback','announcements']], ['ตั้งค่าระบบ',['users','audit','settings']] ];
  const state={modules:{},roles:{},user:null,module:'dashboard',page:1,q:'',status:'',stockCampaignId:'',taskQueue:'open_all',dateFrom:'',dateTo:'',datePreset:'all',options:{},optionItems:{},table:null};
  const thaiProvinces=['กระบี่','กาญจนบุรี','กาฬสินธุ์','กำแพงเพชร','ขอนแก่น','จันทบุรี','ฉะเชิงเทรา','ชลบุรี','ชัยนาท','ชัยภูมิ','ชุมพร','เชียงราย','เชียงใหม่','ตรัง','ตราด','ตาก','นครนายก','นครปฐม','นครพนม','นครราชสีมา','นครศรีธรรมราช','นครสวรรค์','นนทบุรี','นราธิวาส','น่าน','บึงกาฬ','บุรีรัมย์','ปทุมธานี','ประจวบคีรีขันธ์','ปราจีนบุรี','ปัตตานี','พระนครศรีอยุธยา','พะเยา','พังงา','พัทลุง','พิจิตร','พิษณุโลก','เพชรบุรี','เพชรบูรณ์','แพร่','ภูเก็ต','มหาสารคาม','มุกดาหาร','แม่ฮ่องสอน','ยโสธร','ยะลา','ร้อยเอ็ด','ระนอง','ระยอง','ราชบุรี','ลพบุรี','ลำปาง','ลำพูน','เลย','ศรีสะเกษ','สกลนคร','สงขลา','สตูล','สมุทรปราการ','สมุทรสงคราม','สมุทรสาคร','สระแก้ว','สระบุรี','สิงห์บุรี','สุโขทัย','สุพรรณบุรี','สุราษฎร์ธานี','สุรินทร์','หนองคาย','หนองบัวลำภู','อ่างทอง','อำนาจเจริญ','อุดรธานี','อุตรดิตถ์','อุทัยธานี','อุบลราชธานี'];
  function detectThaiProvince(text){
    if(!text)return '';
    if(/(กรุงเทพมหานคร|กรุงเทพฯ|กรุงเทพ|กทม\.?)/.test(text))return 'กรุงเทพมหานคร';
    for(const p of thaiProvinces){if(text.includes(p))return p;}
    if(text.includes('อยุธยา'))return 'พระนครศรีอยุธยา';
    if(text.includes('โคราช'))return 'นครราชสีมา';
    return '';
  }
  function formatThaiPhone(raw){
    const d=String(raw||'').replace(/\D+/g,'');
    if(d.length===10&&d.startsWith('0'))return `${d.slice(0,3)}-${d.slice(3,6)}-${d.slice(6)}`;
    if(d.length===9&&d.startsWith('0'))return `${d.slice(0,2)}-${d.slice(2,5)}-${d.slice(5)}`;
    return raw;
  }
  function formatThaiPhoneAsYouType(raw){
    const d=String(raw||'').replace(/\D+/g,'').slice(0,10);
    if(!d)return '';
    if(/^0[23457]/.test(d)&&d.length<=9){
      if(d.length<=2)return d;
      if(d.length<=5)return `${d.slice(0,2)}-${d.slice(2)}`;
      return `${d.slice(0,2)}-${d.slice(2,5)}-${d.slice(5,9)}`;
    }
    if(d.length<=3)return d;
    if(d.length<=6)return `${d.slice(0,3)}-${d.slice(3)}`;
    return `${d.slice(0,3)}-${d.slice(3,6)}-${d.slice(6,10)}`;
  }
  function applyPhoneMask(el){
    if(!el)return;
    const raw=el.value;
    const pos=el.selectionStart??raw.length;
    const digitsBefore=raw.slice(0,pos).replace(/\D+/g,'').length;
    const formatted=formatThaiPhoneAsYouType(raw);
    if(formatted!==raw){
      el.value=formatted;
      let newPos=0,seen=0;
      while(newPos<formatted.length&&seen<digitsBefore){
        if(/\d/.test(formatted[newPos]))seen++;
        newPos++;
      }
      if(typeof el.setSelectionRange==='function')el.setSelectionRange(newPos,newPos);
    }
  }
  const fmtIsoDate=d=>{const y=d.getFullYear(),m=String(d.getMonth()+1).padStart(2,'0'),day=String(d.getDate()).padStart(2,'0');return `${y}-${m}-${day}`;};
  function computeDatePreset(preset){
    const now=new Date();const today=fmtIsoDate(now);
    if(preset==='today')return {from:today,to:today};
    if(preset==='7d'){const d=new Date(now);d.setDate(d.getDate()-6);return {from:fmtIsoDate(d),to:today};}
    if(preset==='month'){const d=new Date(now.getFullYear(),now.getMonth(),1);return {from:fmtIsoDate(d),to:today};}
    if(preset==='last_month'){const s=new Date(now.getFullYear(),now.getMonth()-1,1),e=new Date(now.getFullYear(),now.getMonth(),0);return {from:fmtIsoDate(s),to:fmtIsoDate(e)};}
    if(preset==='year'){const d=new Date(now.getFullYear(),0,1);return {from:fmtIsoDate(d),to:today};}
    return {from:'',to:''};
  }
  function renderDateFilterBar(){
    const presets=[['all','ทั้งหมด'],['today','วันนี้'],['7d','7 วันล่าสุด'],['month','เดือนนี้'],['last_month','เดือนที่แล้ว'],['year','ปีนี้']];
    return `<div class="date-filter-bar">
      <div class="date-presets">
        <span class="date-presets-label">📅 ช่วงวันที่:</span>
        ${presets.map(([k,lbl])=>`<button type="button" class="date-preset-btn ${state.datePreset===k?'active':''}" data-dpreset="${k}">${esc(lbl)}</button>`).join('')}
      </div>
      <div class="date-inputs">
        <label>ตั้งแต่ <input type="date" id="filter-date-from" value="${esc(state.dateFrom)}"></label>
        <label>ถึง <input type="date" id="filter-date-to" value="${esc(state.dateTo)}"></label>
        ${(state.dateFrom||state.dateTo)?`<button type="button" class="btn small ghost" id="clear-date-filter">✕ ล้างวันที่</button>`:''}
      </div>
    </div>`;
  }
  function wireDateFilterBar(){
    document.querySelectorAll('[data-dpreset]').forEach(b=>b.addEventListener('click',()=>{
      const p=b.dataset.dpreset;state.datePreset=p;
      const {from,to}=computeDatePreset(p);
      state.dateFrom=from;state.dateTo=to;state.page=1;render();
    }));
    $('#filter-date-from')?.addEventListener('change',e=>{state.dateFrom=e.target.value;state.datePreset='custom';state.page=1;render();});
    $('#filter-date-to')?.addEventListener('change',e=>{state.dateTo=e.target.value;state.datePreset='custom';state.page=1;render();});
    $('#clear-date-filter')?.addEventListener('click',()=>{state.dateFrom='';state.dateTo='';state.datePreset='all';state.page=1;render();});
  }
  const csrf=()=> $('meta[name="csrf-token"]')?.content || '';
  const api=async(action,params={},method='GET',body=null)=>{
    const url=new URL(location.pathname,location.href);url.searchParams.set('api',action);for(const[k,v]of Object.entries(params)){if(v!==undefined&&v!==null&&v!=='')url.searchParams.set(k,v);}
    const response=await fetch(url,{method,credentials:'same-origin',headers:{...(method!=='GET'?{'Content-Type':'application/json','X-CSRF-Token':csrf()}:{}),'Accept':'application/json'},body:body===null?null:JSON.stringify(body),cache:'no-store'});
    const data=await response.json().catch(()=>({error:`HTTP ${response.status}`}));
    if(!response.ok)throw new Error(data.error || `HTTP ${response.status}`);
    return data;
  };
  const toast=(msg,error=false)=>{const root=$('#toast-root');if(!root){const el=$('#auth-message');if(el)el.textContent=msg;return;}const box=document.createElement('div');box.className='toast'+(error?' error':'');box.textContent=msg;root.append(box);setTimeout(()=>box.remove(),4300);};
  const formData=el=>Object.fromEntries(new FormData(el).entries());
  async function authForms(){
    const login=$('#login-form');if(login)login.addEventListener('submit',async e=>{e.preventDefault();const btn=$('button[type="submit"]',login);btn.disabled=true;try{await api('login',{},'POST',formData(login));location.reload();}catch(err){toast(err.message);}finally{btn.disabled=false;}});
    const setup=$('#setup-form');if(setup)setup.addEventListener('submit',async e=>{e.preventDefault();const btn=$('button[type="submit"]',setup);btn.disabled=true;try{await api('install',{},'POST',formData(setup));location.reload();}catch(err){toast(err.message);}finally{btn.disabled=false;}});
  }
  const roleAllows=(module,write=false)=>{
    const role=state.user?.role;if(role==='admin')return true;
    const allow={manager:['dashboard','wallboard','reports','contacts','campaigns','categories','donations','receivers','hadeeya','stock_lots','inventory_moves','shipments','delivery_companies','tasks','feedback','announcements'],finance:['dashboard','wallboard','reports','contacts','campaigns','donations','receivers'],callcenter:['dashboard','wallboard','contacts','campaigns','donations','receivers','tasks','feedback'],live:['dashboard','wallboard','contacts','campaigns','donations','receivers','announcements'],warehouse:['dashboard','wallboard','hadeeya','stock_lots','inventory_moves','shipments','delivery_companies','donations'],auditor:['dashboard','wallboard','reports','contacts','campaigns','categories','donations','receivers','hadeeya','stock_lots','inventory_moves','shipments','delivery_companies','tasks','feedback','announcements','audit'],viewer:['dashboard','wallboard','announcements']};
    if(module==='settings')return true;
    if(!allow[role]?.includes(module))return false;
    if(write&&['viewer','auditor'].includes(role))return false;
    if(write&&role==='live'&&!['contacts','donations'].includes(module))return false;
    return true;
  };
  const labelFor=m=>state.modules[m]?.label||({dashboard:'ภาพรวมระบบ',wallboard:'จอสดระดมทุน (LIVE)',reports:'รายงานและสถิติ',users:'ผู้ใช้งานและสิทธิ์',audit:'ประวัติการทำงาน',settings:'ตั้งค่าส่วนตัว'}[m]||m);
  function makeNav(){
    $('#nav-main').innerHTML=groups.map(([name,items])=>{
      const visible=items.filter(m=>roleAllows(m));
      if(!visible.length)return '';
      return `<div class="side-section" style="padding-top:16px">${esc(name)}</div>${visible.map(m=>`<a class="nav-link ${m===state.module?'active':''}" href="?module=${m}" data-nav="${m}"><span class="nav-icon">${icons[m]}</span>${esc(labelFor(m))}</a>`).join('')}`;
    }).join('');
    const mobile=['dashboard','contacts','donations','tasks','settings'].filter(m=>roleAllows(m));
    $('#mobile-nav').innerHTML=mobile.map(m=>`<button data-nav="${m}" class="${m===state.module?'active':''}"><span>${icons[m]}</span>${esc(m==='dashboard'?'หน้าแรก':m==='contacts'?'สมาชิก':m==='donations'?'บริจาค':m==='tasks'?'ติดตาม':'ตั้งค่า')}</button>`).join('');
    $('#crumb-current').textContent=labelFor(state.module);
    document.querySelectorAll('[data-nav]').forEach(n=>n.addEventListener('click',e=>{e.preventDefault();navigate(n.dataset.nav);}));
  }
  const closeSidebar=()=>{$('#sidebar')?.classList.remove('show');$('#overlay')?.classList.remove('show');};
  const modal=(title,html,wide=false)=>{$('#modal-title').textContent=title;$('#modal-body').innerHTML=html;$('#modal-backdrop .modal')?.classList.toggle('wide',!!wide);$('#modal-backdrop').classList.remove('hidden');};
  const closeModal=()=>$('#modal-backdrop')?.classList.add('hidden');
  const header=(tag,title,description,actions='')=>`<div class="page-title"><div><div class="eyebrow">${esc(tag)}</div><h1>${esc(title)}</h1><p>${esc(description)}</p></div><div class="title-actions">${actions}</div></div>`;
  const btn=(title,action,cls='')=>`<button class="btn ${cls}" data-action="${action}">${title}</button>`;
  function navigate(module,replace=false){
    if(!roleAllows(module)){toast('ไม่มีสิทธิ์เข้าถึงโมดูลนี้',true);return;}
    state.module=module;state.page=1;state.q='';state.status='';state.stockCampaignId='';state.taskQueue='open_all';state.dateFrom='';state.dateTo='';state.datePreset='all';state.options={};closeSidebar();
    if(!replace)history.pushState({module},'',`?module=${encodeURIComponent(module)}`);makeNav();render();
  }
  function openStockReportForCampaign(campaignId=''){
    if(!roleAllows('stock_lots')){toast('ไม่มีสิทธิ์เข้าถึงล็อตและคลังสินค้า',true);return;}
    state.module='stock_lots';state.page=1;state.q='';state.status='';state.stockCampaignId=campaignId||'';
    const qs=state.stockCampaignId?`?module=stock_lots&campaign_id=${encodeURIComponent(state.stockCampaignId)}`:'?module=stock_lots';
    history.pushState({module:'stock_lots',campaign_id:state.stockCampaignId},'',qs);
    makeNav();closeSidebar();render();
  }
  let wbCleanupFn = null;
  function stopWallboardTimers(){
    if(typeof wbCleanupFn === 'function'){
      try{wbCleanupFn();}catch(_){}
      wbCleanupFn = null;
    }
  }
  async function render(){
    stopWallboardTimers();
    const main=$('#page-content');main.innerHTML='<div class="loading-state">กำลังโหลดข้อมูล…</div>';
    try{if(state.module==='dashboard')await dashboard();else if(state.module==='wallboard')await wallboardPage();else if(state.module==='reports')await reports();else if(state.module==='users')await usersPage();else if(state.module==='audit')await auditPage();else if(state.module==='settings')await settingsPage();else if(state.modules[state.module])await recordsPage();else navigate('dashboard',true);}
    catch(err){main.innerHTML=`<div class="panel empty"><div class="empty-icon">⚠</div><h3>ไม่สามารถโหลดข้อมูล</h3><p>${esc(err.message)}</p><button class="btn" id="retry-page">ลองอีกครั้ง</button></div>`;$('#retry-page')?.addEventListener('click',render);}
  }
  async function dashboard(){
    const a=await api('summary');const c=a.counts;
    const stats=[['ผู้บริจาค / สมาชิก',num(c.contacts),'contacts','ข้อมูลสมาชิกทั้งหมด'],['ยอดบริจาคยืนยัน',money(a.confirmed_satang),'donations','ไม่นับรายการรอและยกเลิก'],['โครงการทั้งหมด',num(c.campaigns),'campaigns','จำนวนโครงการที่บันทึก'],['การจัดส่งทั้งหมด',num(c.shipments),'shipments','รายการจัดส่ง / คืน']];
    const trend=buildTrendChart(a.by_month, a.by_month_counts||{}, 'ยังไม่มีรายการบริจาคที่ยืนยัน', currentChartMode);
    let campaigns=Object.entries(a.by_campaign||{});const campaignNames=await optionNames('campaigns').catch(()=>({}));const max=Math.max(1,...campaigns.map(x=>x[1]));
    const campCounts=a.by_campaign_counts||{};
    $('#page-content').innerHTML=header('OVERVIEW / DASHBOARD','ภาพรวมระบบ','สรุปข้อมูลการดำเนินงานจากข้อมูลจริงในระบบ',roleAllows('donations',true)?btn('＋ เพิ่มรายการบริจาค','new-donation','primary'):'')+
      `<div class="stat-grid">${stats.map(([name,val,mod,sub])=>`<div class="stat-card"><div class="stat-top">${esc(name)}<span class="stat-icon">${icons[mod]}</span></div><div class="stat-num">${esc(val)}</div><div class="stat-sub">${esc(sub)}</div></div>`).join('')}</div>
      <div class="dashboard-grid"><section class="panel"><div class="panel-head"><div><h3>แนวโน้มยอดบริจาค</h3><small>ยอดเงินรวม <strong>${money(trend.totalSatang)}</strong> · จำนวน <strong>${num(trend.totalCount)}</strong> รายการ</small></div><div class="chart-toggle-pill"><button type="button" class="chart-mode-btn ${currentChartMode==='amount'?'active':''}" data-chart-mode="amount" title="ดูกราฟเปรียบเทียบตามยอดเงิน (บาท)">฿ ยอดเงิน</button><button type="button" class="chart-mode-btn ${currentChartMode==='count'?'active':''}" data-chart-mode="count" title="ดูกราฟเปรียบเทียบตามจำนวนรายการบริจาค"># จำนวนรายการ</button></div></div><div class="bars" id="trend-bars">${trend.html}</div><div class="chart-spacer"></div></section><section class="panel"><div class="panel-head"><div><h3>ยอดบริจาคตามโครงการ</h3><small>เรียงตามยอดรวม</small></div></div><div class="stat-list">${campaigns.length?campaigns.map(([id,amount])=>{const cCnt=campCounts[id]||0; const cPct=a.confirmed_satang>0?Math.round((amount/a.confirmed_satang)*100):0; return `<div><div class="stat-list-row"><span>${esc(campaignNames[id]||id)}</span><strong>${money(amount)} <small class="campaign-count-badge">(${num(cCnt)} รายการ · ${cPct}%)</small></strong></div><div class="progress-line"><div class="w-pct-${Math.min(100,Math.max(0,Math.round(amount/max*100)))}"></div></div></div>`;}).join(''):'<div class="empty">ยังไม่มีข้อมูล</div>'}</div></section></div>
      <div class="dashboard-grid"><section class="panel"><div class="panel-head"><h3>ภาพรวมการดำเนินงาน</h3></div><div class="stat-list">${[['รายการบริจาคทั้งหมด',num(c.donations)],['งานติดตาม',num(c.tasks)],['รายการฮาดียะห์',num(c.hadeeya)],['ล็อตสินค้า',num(c.stock_lots)],['ความคิดเห็น / ข้อเสนอแนะ',num(c.feedback)]].map(([k,v])=>`<div class="stat-list-row"><span>${esc(k)}</span><strong>${esc(v)}</strong></div>`).join('')}</div></section><section class="panel"><div class="panel-head"><h3>ประกาศล่าสุด</h3></div>${(a.announcements||[]).length?(a.announcements||[]).map(p=>`<div class="item-row"><span class="mini-dot"></span><div><div class="item-title">${esc(p.title)}</div><div class="item-small">${esc(dateDisplay(p.created_at))}</div></div></div>`).join(''):'<div class="empty">ยังไม่มีประกาศ</div>'}</section></div>`;
    document.querySelectorAll('[data-chart-mode]').forEach(btn => {
      btn.onclick = () => {
        currentChartMode = btn.dataset.chartMode;
        document.querySelectorAll('[data-chart-mode]').forEach(b => b.classList.toggle('active', b.dataset.chartMode === currentChartMode));
        const updated = buildTrendChart(a.by_month, a.by_month_counts||{}, 'ยังไม่มีรายการบริจาคที่ยืนยัน', currentChartMode);
        const barsEl = $('#trend-bars');
        if(barsEl) barsEl.innerHTML = updated.html;
      };
    });
    $('[data-action="new-donation"]')?.addEventListener('click',()=>{navigate('donations');setTimeout(()=>openForm('donations'),120);});
  }

  // --- Live Fundraising TV Wallboard (Broadcast Studio Mode) ---
  let wbSelectedCampaign = 'all';
  let wbScope = 'all';
  let wbAudioCtx = null;
  function playBroadcastChime(){
    try{
      const Ctx = window.AudioContext || window.webkitAudioContext;
      if(!Ctx) return;
      if(!wbAudioCtx) wbAudioCtx = new Ctx();
      if(wbAudioCtx.state === 'suspended') wbAudioCtx.resume();
      const now = wbAudioCtx.currentTime;
      [[587.33, 0, 0.38], [880.0, 0.14, 0.65]].forEach(([freq, offset, dur]) => {
        const osc = wbAudioCtx.createOscillator();
        const gain = wbAudioCtx.createGain();
        osc.type = 'triangle';
        osc.frequency.setValueAtTime(freq, now + offset);
        gain.gain.setValueAtTime(0.001, now + offset);
        gain.gain.exponentialRampToValueAtTime(0.18, now + offset + 0.03);
        gain.gain.exponentialRampToValueAtTime(0.0001, now + offset + dur);
        osc.connect(gain);
        gain.connect(wbAudioCtx.destination);
        osc.start(now + offset);
        osc.stop(now + offset + dur + 0.02);
      });
    }catch(_){}
  }

  async function wallboardPage(){
    let soundOn = localStorage.getItem('wb-sound') !== '0';
    let strictPrivacy = localStorage.getItem('wb-privacy') === '1';

    const defaultWidgets = { hero:true, goal:true, kpis:true, map:true, ranking:true, feed:true, celebrate:true, cleanChrome:false };
    let wbWidgets = { ...defaultWidgets };
    try{
      const saved = JSON.parse(localStorage.getItem('wb-widgets-v1') || 'null');
      if(saved && typeof saved === 'object') wbWidgets = { ...defaultWidgets, ...saved };
    }catch(_){}
    const ensureAtLeastOneWidget = () => {
      if(!wbWidgets.hero && !wbWidgets.goal && !wbWidgets.kpis && !wbWidgets.map && !wbWidgets.ranking && !wbWidgets.feed){
        wbWidgets.ranking = true;
      }
    };
    ensureAtLeastOneWidget();
    const saveWidgets = () => localStorage.setItem('wb-widgets-v1', JSON.stringify(wbWidgets));

    const scenePresets = {
      all:     { hero:true,  goal:true,  kpis:true,  map:true,  ranking:true,  feed:true  },
      hero:    { hero:true,  goal:true,  kpis:true,  map:false, ranking:false, feed:false },
      ranking: { hero:false, goal:false, kpis:false, map:false, ranking:true,  feed:false },
      map:     { hero:false, goal:false, kpis:false, map:true,  ranking:false, feed:false },
      geo:     { hero:false, goal:false, kpis:false, map:true,  ranking:true,  feed:false },
      feed:    { hero:false, goal:false, kpis:false, map:false, ranking:false, feed:true  }
    };
    const detectActivePreset = () => {
      for(const [k, p] of Object.entries(scenePresets)){
        if(p.hero===wbWidgets.hero && p.goal===wbWidgets.goal && p.kpis===wbWidgets.kpis && p.map===wbWidgets.map && p.ranking===wbWidgets.ranking && p.feed===wbWidgets.feed) return k;
      }
      return 'custom';
    };

    const defaultPlaylistSteps = [
      { key:'ranking', label:'🏆 อันดับจังหวัดสูงสุด', enabled:true,  seconds:10 },
      { key:'map',     label:'🗺️ แผนที่ประเทศไทย',     enabled:true,  seconds:5  },
      { key:'feed',    label:'♥ รายการร่วมบุญล่าสุด',  enabled:true,  seconds:8  },
      { key:'hero',    label:'💰 ยอดรวม & เป้าหมาย',   enabled:false, seconds:8  },
      { key:'geo',     label:'🗺️ แผนที่ + จังหวัดคู่กัน', enabled:false, seconds:8  },
      { key:'all',     label:'🎬 ครบทุกส่วน',          enabled:false, seconds:10 }
    ];
    let wbPlaylist = { playing: false, steps: defaultPlaylistSteps.map(s => ({ ...s })) };
    try{
      const savedPl = JSON.parse(localStorage.getItem('wb-playlist-v1') || 'null');
      if(savedPl && typeof savedPl === 'object'){
        wbPlaylist.playing = !!savedPl.playing;
        if(Array.isArray(savedPl.steps)){
          wbPlaylist.steps = defaultPlaylistSteps.map(def => {
            const found = savedPl.steps.find(x => x.key === def.key);
            if(!found) return { ...def };
            return { ...def, enabled: !!found.enabled, seconds: Math.max(2, Math.min(300, parseInt(found.seconds, 10) || def.seconds)) };
          });
        }
      }
    }catch(_){}
    const savePlaylist = () => localStorage.setItem('wb-playlist-v1', JSON.stringify(wbPlaylist));

    const [initialData, thGeo] = await Promise.all([
      api('wallboard', { campaign_id: wbSelectedCampaign, scope: wbScope }),
      loadThailandGeo().catch(() => null)
    ]);

    let currentData = initialData;
    let displayedSatang = Number(initialData.confirmed_satang || 0);
    let animFrame = null;
    let seenIds = new Set((initialData.recent_feed || []).map(x => x.id));
    let highlightedIds = new Set();
    let pulseProvince = (initialData.recent_feed || []).find(x => x.province)?.province || (initialData.top_provinces?.[0]?.province || '');
    let celebrateTimer = null;
    let wakeLockSentinel = null;
    let isMapDragging = false;
    let isSceneTransitioning = false;

    const geoProvLookup = {};
    if(thGeo?.provinces){ thGeo.provinces.forEach(gp => { geoProvLookup[gp.th] = gp; }); }

    const box = $('#page-content');
    box.innerHTML = `<div class="wb-shell ${wbWidgets.cleanChrome?'wb-clean-chrome':''}" id="wb-shell">
      <button type="button" class="wb-floating-restore ${wbWidgets.cleanChrome?'':'hidden'}" id="wb-restore-chrome-btn" title="แสดงแถบตั้งค่าและปุ่มควบคุม">⚙ ตั้งค่าจอ LIVE</button>

      <div class="wb-topbar">
        <div class="wb-brand">
          <span class="wb-live-pill"><i class="wb-live-dot"></i> LIVE</span>
          <div>
            <div class="wb-brand-title">WHITE CHANNEL · จอสดรายงานยอดระดมทุน</div>
            <div class="wb-brand-sub">อัปเดตข้อมูลอัตโนมัติทุก 5 วินาที</div>
          </div>
          <div class="wb-clock" id="wb-clock">--:--:-- น.</div>
        </div>

        <div class="wb-controls">
          <select class="wb-select" id="wb-campaign-select" aria-label="เลือกโครงการที่แสดงบนจอทีวี"></select>
          <div class="wb-toggle-group">
            <button type="button" class="wb-scope-btn ${wbScope==='all'?'active':''}" data-wb-scope="all">ยอดสะสมโครงการ</button>
            <button type="button" class="wb-scope-btn ${wbScope==='today'?'active':''}" data-wb-scope="today">ยอดเฉพาะวันนี้</button>
          </div>
          <button type="button" class="wb-ctrl-btn ${soundOn?'active':''}" id="wb-sound-btn" title="เปิด/ปิดเสียงกระดิ่งเมื่อมียอดบริจาคใหม่">${soundOn?'🔔 เสียงเปิด':'🔕 ปิดเสียง'}</button>
          <button type="button" class="wb-ctrl-btn ${strictPrivacy?'active':''}" id="wb-privacy-btn" title="สลับโหมดซ่อนชื่อผู้บริจาคทั้งหมดบนหน้าจอ">${strictPrivacy?'👁 ซ่อนชื่อทั้งหมด':'👁 แสดงชื่อย่อ'}</button>
          <button type="button" class="wb-ctrl-btn" id="wb-test-alert-btn" title="ทดสอบเสียงกระดิ่งและแบนเนอร์ฉลองยอดใหม่">✦ ทดสอบ</button>
          <button type="button" class="wb-ctrl-btn fullscreen-btn" id="wb-fullscreen-btn">⛶ เต็มจอทีวี</button>
        </div>
      </div>

      <div class="wb-scene-bar">
        <div class="wb-scene-presets">
          <span class="wb-scene-label">🎬 ฉาก LIVE:</span>
          <button type="button" class="wb-scene-pill" data-wb-preset="all">ครบทุกส่วน</button>
          <button type="button" class="wb-scene-pill" data-wb-preset="hero">💰 ยอด & เป้าหมาย</button>
          <button type="button" class="wb-scene-pill" data-wb-preset="ranking">🏆 อันดับจังหวัด</button>
          <button type="button" class="wb-scene-pill" data-wb-preset="map">🗺️ แผนที่</button>
          <button type="button" class="wb-scene-pill" data-wb-preset="geo">🗺️ แผนที่+จังหวัด</button>
          <button type="button" class="wb-scene-pill" data-wb-preset="feed">♥ รายการล่าสุด</button>
        </div>

        <div class="wb-controls">
          <button type="button" class="wb-ctrl-btn ${wbPlaylist.playing?'active':''}" id="wb-autoplay-btn" title="เปิด/ปิดโหมดสลับหน้าจออัตโนมัติตามเวลาที่ตั้งไว้">▶ สลับหน้าอัตโนมัติ</button>
          <div class="wb-picker-wrap" id="wb-playlist-wrap">
            <button type="button" class="wb-ctrl-btn" id="wb-playlist-btn" title="เลือกหน้าและตั้งจำนวนวินาทีของการสลับหน้าอัตโนมัติ">⏱ ตั้งเวลาสลับ ▾</button>
            <div class="wb-playlist-popover hidden" id="wb-playlist-popover">
              <div class="wb-popover-title"><span>ลำดับและเวลาสลับหน้าอัตโนมัติ</span><small class="muted">วินาที/หน้า</small></div>
              ${wbPlaylist.steps.map(st => `<div class="wb-playlist-row">
                <label><input type="checkbox" data-pl-chk="${esc(st.key)}" ${st.enabled?'checked':''}> <span>${esc(st.label)}</span></label>
                <span class="wb-sec-wrap"><input type="number" class="wb-sec-input" min="2" max="300" data-pl-sec="${esc(st.key)}" value="${st.seconds}"> วิ</span>
              </div>`).join('')}
            </div>
          </div>
          <button type="button" class="wb-ctrl-btn" id="wb-clean-chrome-btn" title="ซ่อนแถบเมนูด้านบนทั้งหมด เพื่อนำภาพเฉพาะส่วนที่เลือกขึ้นจอทีวีสดหรือ OBS">📺 ซ่อนแถบเมนู</button>
          <div class="wb-picker-wrap" id="wb-picker-wrap">
            <button type="button" class="wb-ctrl-btn" id="wb-picker-btn">🎛 ผสมส่วนเอง ▾</button>
            <div class="wb-widget-popover hidden" id="wb-widget-popover">
              <div class="wb-popover-title"><span>เลือกส่วนที่ต้องการให้ออกจอ LIVE</span><small class="muted">เลือกผสมได้</small></div>
              <label class="wb-widget-chk"><input type="checkbox" data-wb-wchk="hero"> <span>💰 ยอดบริจาคหลัก</span></label>
              <label class="wb-widget-chk"><input type="checkbox" data-wb-wchk="goal"> <span>🎯 หลอดความคืบหน้าเป้าหมาย</span></label>
              <label class="wb-widget-chk"><input type="checkbox" data-wb-wchk="kpis"> <span>📊 การ์ดสถิติย่อย 4 ช่อง</span></label>
              <label class="wb-widget-chk"><input type="checkbox" data-wb-wchk="map"> <span>🗺️ แผนที่ประเทศไทย 77 จังหวัด</span></label>
              <label class="wb-widget-chk"><input type="checkbox" data-wb-wchk="ranking"> <span>🏆 อันดับจังหวัดสูงสุด</span></label>
              <label class="wb-widget-chk"><input type="checkbox" data-wb-wchk="feed"> <span>♥ รายการร่วมบริจาคล่าสุด</span></label>
              <div class="wb-popover-divider"></div>
              <label class="wb-widget-chk"><input type="checkbox" data-wb-wchk="celebrate"> <span>🎉 แถบแจ้งเตือนเมื่อมียอดใหม่เข้า</span></label>
            </div>
          </div>
        </div>
      </div>

      <div id="wb-celebrate-slot" class="hidden"></div>

      <div class="wb-grid" id="wb-dynamic-grid"></div>
      <div class="progress-line wb-playlist-bar ${wbPlaylist.playing?'':'hidden'}" id="wb-playlist-bar"><div id="wb-playlist-fill" class="w-pct-0"></div></div>
    </div>`;

    const shellEl = $('#wb-shell');
    const clockEl = $('#wb-clock');
    const campSelectEl = $('#wb-campaign-select');
    const dynGridEl = $('#wb-dynamic-grid');

    const updateClock = () => {
      if(!clockEl) return;
      const now = new Date();
      const hh = String(now.getHours()).padStart(2, '0');
      const mm = String(now.getMinutes()).padStart(2, '0');
      const ss = String(now.getSeconds()).padStart(2, '0');
      clockEl.textContent = `${hh}:${mm}:${ss} น.`;
    };
    updateClock();
    const clockTimer = setInterval(updateClock, 1000);

    const activeRollTimers = new WeakMap();
    const spawnDeltaPop = (boxEl, deltaSatang) => {
      if(!boxEl || !(deltaSatang > 0)) return;
      boxEl.querySelectorAll('.wb-delta-pop').forEach(n => n.remove());
      const badge = document.createElement('span');
      badge.className = 'wb-delta-pop';
      badge.textContent = `+${money(deltaSatang)}`;
      boxEl.appendChild(badge);
      setTimeout(() => badge.remove(), 1800);
    };

    const pulseBoxEl = (boxEl) => {
      if(!boxEl) return;
      boxEl.classList.remove('is-pulsing');
      void boxEl.offsetWidth;
      boxEl.classList.add('is-pulsing');
      setTimeout(() => boxEl.classList.remove('is-pulsing'), 1400);
    };

    const rollMoneyElement = (el, fromSatang, toSatang, opts = {}) => {
      if(!el) return;
      const prefix = opts.prefix || '';
      const duration = opts.duration || 1150;
      const boxEl = opts.boxEl || el.closest('.wb-hero-amount-wrap, .wb-ranking-solo-total, .wb-solo-prov-card, .wb-top-prov-row, .wb-kpi-box');
      const prevFrame = activeRollTimers.get(el);
      if(prevFrame) cancelAnimationFrame(prevFrame);

      const startVal = Math.max(0, Math.round(fromSatang));
      const endVal = Math.max(0, Math.round(toSatang));
      const diff = endVal - startVal;

      if(opts.pulse && boxEl){
        pulseBoxEl(boxEl);
        if(opts.deltaSatang > 0) spawnDeltaPop(boxEl, opts.deltaSatang);
      }

      if(diff === 0){
        el.classList.remove('wb-num-rolling');
        el.textContent = prefix + money(endVal);
        return;
      }

      el.classList.add('wb-num-rolling');
      const startTime = performance.now();

      const step = (ts) => {
        if(!el.isConnected) return;
        const t = Math.min(1, (ts - startTime) / duration);
        const eased = 1 - Math.pow(1 - t, 3);
        const cur = Math.round(startVal + diff * eased);
        if(opts.trackHero) displayedSatang = cur;

        if(t < 1){
          el.textContent = prefix + money(cur);
          activeRollTimers.set(el, requestAnimationFrame(step));
        } else {
          if(opts.trackHero) displayedSatang = endVal;
          el.classList.remove('wb-num-rolling');
          el.textContent = prefix + money(endVal);
          activeRollTimers.delete(el);
        }
      };
      activeRollTimers.set(el, requestAnimationFrame(step));
    };

    const triggerMoneyInAnimation = (deltaSatang, provinceName = '') => {
      const delta = Math.max(100, Number(deltaSatang || 0));
      const totalConfirmed = Number(currentData.confirmed_satang || 0);
      const fromTotal = Math.max(0, totalConfirmed - delta);

      const heroEl = $('#wb-hero-amount');
      if(heroEl){
        rollMoneyElement(heroEl, fromTotal, totalConfirmed, { pulse: true, deltaSatang: delta, duration: 1200, trackHero: true });
      }
      const soloTotalEl = $('#wb-solo-total-amount');
      if(soloTotalEl){
        rollMoneyElement(soloTotalEl, fromTotal, totalConfirmed, { pulse: true, deltaSatang: delta, duration: 1200 });
      }
      const kpiTodayEl = $('#wb-kpi-today-amount');
      if(kpiTodayEl){
        const todayTot = Number(currentData.today_confirmed_satang || 0);
        rollMoneyElement(kpiTodayEl, Math.max(0, todayTot - delta), todayTot, { pulse: true, deltaSatang: delta, duration: 1150 });
      }
      if(provinceName){
        shellEl.querySelectorAll('[data-wb-prov-amt]').forEach(pEl => {
          if(pEl.dataset.wbProvAmt === provinceName){
            const pTarget = Number((currentData.province_amounts || {})[provinceName] || delta);
            const pFrom = Math.max(0, pTarget - delta);
            rollMoneyElement(pEl, pFrom, pTarget, { pulse: true, deltaSatang: delta, duration: 1200 });
          }
        });
        const hoverPillStrong = $('#wb-map-hover-pill strong');
        if(hoverPillStrong && (wbHoveredProv || pulseProvince) === provinceName){
          const pTarget = Number((currentData.province_amounts || {})[provinceName] || delta);
          rollMoneyElement(hoverPillStrong, Math.max(0, pTarget - delta), pTarget, { duration: 1150 });
        }
      }
    };

    const showCelebration = (item) => {
      if(!wbWidgets.celebrate) return;
      const slot = $('#wb-celebrate-slot');
      if(!slot || !item) return;
      const who = strictPrivacy ? 'ผู้มีจิตศรัทธา' : (item.donor_short || 'ผู้มีจิตศรัทธา');
      const provTxt = item.province ? ` (จ.${item.province})` : '';
      const amt = Number(item.amount_satang || 0);
      slot.className = 'wb-celebrate';
      slot.innerHTML = `<div class="wb-celebrate-main"><span>🎉 ยอดร่วมบุญใหม่!</span> <strong>${esc(who + provTxt)}</strong> <span>ร่วมบริจาคใน ${esc(item.campaign_name || '')}</span></div><span class="wb-celebrate-amt" id="wb-celebrate-amt">+${esc(money(amt))}</span>`;
      const celAmtEl = $('#wb-celebrate-amt');
      if(celAmtEl && amt > 0){
        rollMoneyElement(celAmtEl, 0, amt, { prefix: '+', duration: 950 });
      }
      if(celebrateTimer) clearTimeout(celebrateTimer);
      celebrateTimer = setTimeout(() => { slot.className = 'hidden'; }, 7500);
    };

    const [baseMapX, baseMapY, baseMapW, baseMapH] = thGeo?.viewBox || [0, 0, 608, 1080];
    let wbMapCam = { x: baseMapX, y: baseMapY, w: baseMapW, h: baseMapH };
    let wbHoveredProv = '';

    const buildMapSvgMarkup = (data, isTall = false) => {
      if(!thGeo?.provinces?.length) return '<div class="muted mini">กำลังเตรียมแผนที่…</div>';
      const provAmts = data.province_amounts || {};
      const maxAmt = Math.max(1, ...Object.values(provAmts).map(v => Number(v) || 0));
      const vb = wbMapCam;
      const paths = thGeo.provinces.map(gp => {
        const amt = Number(provAmts[gp.th] || 0);
        let cls = '';
        if(amt > 0){
          const r = Math.sqrt(amt / maxAmt);
          cls = r >= 0.8 ? 'w-h4' : r >= 0.55 ? 'w-h3' : r >= 0.3 ? 'w-h2' : 'w-h1';
        }
        const pCls = gp.th === pulseProvince ? 'is-pulse-prov' : '';
        return `<path class="wb-prov-path ${cls} ${pCls}" data-wb-prov="${esc(gp.th)}" d="${gp.d}"><title>จ.${esc(gp.th)} — ${amt > 0 ? money(amt) : '฿0.00'}</title></path>`;
      }).join('');

      const placedLbls = [];
      const targetGp = pulseProvince ? geoProvLookup[pulseProvince] : null;
      if(targetGp) placedLbls.push([targetGp.cx, targetGp.cy]);

      const topPins = (data.top_provinces || []).slice(0, isTall ? 6 : 3).map(tp => {
        if(tp.province === pulseProvince) return '';
        const gp = geoProvLookup[tp.province];
        if(!gp) return '';
        const tooClose = placedLbls.some(([px, py]) => Math.abs(px - gp.cx) < 105 && Math.abs(py - gp.cy) < 38);
        const showLbl = isTall && !tooClose;
        if(showLbl) placedLbls.push([gp.cx, gp.cy]);
        const lx = gp.cx >= 290 ? gp.cx + 12 : gp.cx - 12;
        const anchor = gp.cx >= 290 ? 'start' : 'end';
        return `<g>
          <circle class="wb-top-pin-dot" cx="${gp.cx}" cy="${gp.cy}" r="6.5"></circle>
          ${showLbl ? `<text class="wb-map-label" x="${lx}" y="${gp.cy + 6}" text-anchor="${anchor}">${esc(tp.province)}</text>` : ''}
        </g>`;
      }).join('');

      let pulseSvg = '';
      if(targetGp){
        const lx = targetGp.cx >= 290 ? targetGp.cx + 15 : targetGp.cx - 15;
        const anchor = targetGp.cx >= 290 ? 'start' : 'end';
        pulseSvg = `<g>
          <circle class="wb-pulse-ring" cx="${targetGp.cx}" cy="${targetGp.cy}" r="30"></circle>
          <circle class="wb-pulse-ring ring-2" cx="${targetGp.cx}" cy="${targetGp.cy}" r="30"></circle>
          <circle class="wb-pulse-dot" cx="${targetGp.cx}" cy="${targetGp.cy}" r="8.5"></circle>
          <text class="wb-map-label pulse-lbl" x="${lx}" y="${targetGp.cy + 6}" text-anchor="${anchor}">${esc(pulseProvince)}</text>
        </g>`;
      }

      const controlsHtml = `<div class="wb-map-controls">
          <button type="button" class="wb-map-zoom-btn" id="wb-map-zin" title="ซูมเข้า (+)">＋</button>
          <button type="button" class="wb-map-zoom-btn" id="wb-map-zout" title="ซูมออก (−)">−</button>
          <button type="button" class="wb-map-zoom-btn" id="wb-map-zreset" title="รีเซ็ตมุมมองแผนที่">⟲</button>
        </div>`;

      const inspectTarget = wbHoveredProv || pulseProvince || (data.top_provinces?.[0]?.province || '');
      const inspectAmt = inspectTarget ? Number(provAmts[inspectTarget] || 0) : 0;
      const hoverPillHtml = inspectTarget
        ? `<div class="wb-map-hover-pill" id="wb-map-hover-pill"><span>📍 จ.${esc(inspectTarget)}</span><strong>${esc(money(inspectAmt))}</strong></div>`
        : '';

      return `${controlsHtml}<svg class="wb-map-svg" id="wb-live-svg" viewBox="${vb.x.toFixed(1)} ${vb.y.toFixed(1)} ${vb.w.toFixed(1)} ${vb.h.toFixed(1)}" aria-hidden="true"><g>${paths}</g>${topPins}${pulseSvg}</svg>${hoverPillHtml}`;
    };

    const buildMapFooterHtml = (activeCnt) => `<div class="wb-map-footer">
      <span>ร่วมบริจาคแล้ว <strong>${num(activeCnt)} / 77</strong> จังหวัด</span>
      <span class="wb-legend-scale">น้อย <i class="wb-swatch s0"></i><i class="wb-swatch s1"></i><i class="wb-swatch s2"></i><i class="wb-swatch s3"></i><i class="wb-swatch s4"></i> มาก</span>
    </div>`;

    const buildCompactRankingHtml = (data, limit = 5) => {
      const tp = (data.top_provinces || []).slice(0, limit);
      if(!tp.length) return '<div class="muted mini">ยังไม่มีข้อมูลจังหวัดในช่วงนี้</div>';
      return tp.map((p, i) => {
        const mCls = i === 0 ? 'm-1' : i === 1 ? 'm-2' : i === 2 ? 'm-3' : '';
        return `<div class="wb-top-prov-row">
          <div class="wb-top-prov-left">
            <span class="wb-prov-medal ${mCls}">#${i + 1}</span>
            <span class="wb-prov-name">จ.${esc(p.province)}</span>
            <span class="wb-prov-donors">(${num(p.donor_count)} ท่าน)</span>
          </div>
          <strong data-wb-prov-amt="${esc(p.province)}">${esc(money(p.amount_satang))}</strong>
        </div>`;
      }).join('');
    };

    const buildExpandedRankingCard = (data, isSoloScreen) => {
      const sel = data.selected_campaign || { name: 'รวมทุกโครงการระดมทุน' };
      const tp = (data.top_provinces || []).slice(0, 10);
      const maxP = Math.max(1, ...tp.map(x => Number(x.amount_satang) || 0));
      const cardsHtml = tp.length ? `<div class="${isSoloScreen ? 'wb-solo-prov-grid' : 'wb-top-prov-list'}">${tp.map((p, i) => {
        const mCls = i === 0 ? 'm-1' : i === 1 ? 'm-2' : i === 2 ? 'm-3' : '';
        const pct = Math.min(100, Math.max(2, Math.round(((Number(p.amount_satang) || 0) / maxP) * 100)));
        return `<div class="wb-solo-prov-card ${i === 0 ? 'podium-1' : ''}">
          <div class="wb-solo-prov-top">
            <div class="wb-solo-prov-name">
              <span class="wb-prov-medal ${mCls}">#${i + 1}</span>
              <span>จ.${esc(p.province)}</span>
            </div>
            <span class="wb-solo-prov-amt" data-wb-prov-amt="${esc(p.province)}">${esc(money(p.amount_satang))}</span>
          </div>
          <div class="progress-line wb-prov-bar"><div class="w-pct-${pct}"></div></div>
          <div class="wb-solo-prov-meta">
            <span>ผู้บริจาค ${num(p.donor_count)} ท่าน · ${num(p.count)} รายการ</span>
            <span>สัดส่วน ${p.share_pct}%</span>
          </div>
        </div>`;
      }).join('')}</div>` : '<div class="empty">ยังไม่มีข้อมูลจังหวัดที่ร่วมบริจาคในช่วงเวลานี้</div>';

      return `<section class="wb-card">
        <div class="wb-ranking-solo-head">
          <div>
            <h2 class="wb-ranking-solo-title">🏆 อันดับจังหวัดที่ร่วมบริจาคสูงสุด</h2>
            <div class="wb-ranking-solo-sub">${esc(sel.name)} · ${wbScope === 'today' ? `ยอดประจำวันที่ ${esc(data.today_date)}` : 'ยอดสะสมที่ยืนยันแล้ว'}</div>
          </div>
          ${!wbWidgets.hero ? `<div class="wb-ranking-solo-total"><span>ยอดบริจาครวม</span><strong id="wb-solo-total-amount">${esc(money(data.confirmed_satang || 0))}</strong></div>` : ''}
        </div>
        ${cardsHtml}
      </section>`;
    };

    const syncControlsState = () => {
      const activePreset = detectActivePreset();
      shellEl.querySelectorAll('[data-wb-preset]').forEach(btn => {
        btn.classList.toggle('active', btn.dataset.wbPreset === activePreset);
      });
      shellEl.querySelectorAll('[data-wb-wchk]').forEach(chk => {
        const key = chk.dataset.wbWchk;
        chk.checked = !!wbWidgets[key];
      });
      shellEl.classList.toggle('wb-clean-chrome', !!wbWidgets.cleanChrome);
      $('#wb-restore-chrome-btn')?.classList.toggle('hidden', !wbWidgets.cleanChrome);
    };

    const renderWallboardData = (data, isInitial = false) => {
      currentData = data;
      syncControlsState();

      if(campSelectEl){
        const opts = [`<option value="all" ${wbSelectedCampaign==='all'?'selected':''}>★ รวมทุกโครงการระดมทุน</option>`]
          .concat((data.campaigns || []).map(c => `<option value="${esc(c.id)}" ${wbSelectedCampaign===c.id?'selected':''}>${esc(c.name)}${c.status!=='active'?' (ปิดแล้ว)':''}</option>`));
        campSelectEl.innerHTML = opts.join('');
      }

      if(!dynGridEl || isMapDragging) return;
      const prevFeedScroll = $('#wb-feed-scroll-box')?.scrollTop || 0;

      const sel = data.selected_campaign || { name: 'รวมทุกโครงการระดมทุน', goal_satang: 0 };
      const hasHeroCard = wbWidgets.hero || wbWidgets.goal || wbWidgets.kpis;
      const splitGeoCards = (!hasHeroCard && !wbWidgets.feed && wbWidgets.map && wbWidgets.ranking);

      const panels = [];

      // 1. Hero / Goal / KPIs Card
      if(hasHeroCard){
        let goalHtml = '';
        if(wbWidgets.goal){
          const goal = Number(data.goal_satang || 0);
          const confirmed = Number(data.confirmed_satang || 0);
          if(goal > 0){
            const rawPct = data.goal_pct ?? Math.round((confirmed / goal) * 1000) / 10;
            const clampPct = Math.min(100, Math.max(0, Math.round(confirmed / goal * 100)));
            const reached = confirmed >= goal;
            const initBarPct = isInitial ? 0 : clampPct;
            goalHtml = `<div class="wb-goal-section">
              <div class="wb-goal-top">
                <div class="wb-goal-pct">${num(rawPct)}% <small>ของเป้าหมายโครงการ</small></div>
                <div class="wb-goal-target">เป้าหมาย ${esc(money(goal))}</div>
              </div>
              <div class="progress-line wb-mega-bar"><div class="w-pct-${initBarPct}" data-wb-bar-pct="${clampPct}"></div></div>
              <div class="wb-goal-foot">
                <span>${reached ? 'บรรลุเป้าหมายโครงการแล้ว' : `อีก ${money(data.remaining_satang || 0)} ครบเป้าหมาย`}</span>
                ${reached ? '<span class="wb-goal-badge">🎉 ครบ 100%!</span>' : `<span>ยืนยันแล้ว ${num(data.confirmed_count || 0)} รายการ</span>`}
              </div>
            </div>`;
          } else {
            goalHtml = `<div class="wb-goal-section">
              <div class="wb-goal-top">
                <div class="wb-goal-pct">${num(data.confirmed_count || 0)} <small>รายการร่วมบริจาคที่ยืนยันแล้ว</small></div>
                <div class="wb-goal-target">เปิดรับบริจาคไม่จำกัดเป้าหมาย</div>
              </div>
              <div class="progress-line wb-mega-bar"><div class="w-pct-100"></div></div>
              <div class="wb-goal-foot"><span>ผู้ร่วมบุญ ${num(data.unique_donors || 0)} ท่าน</span><span>เฉลี่ย ${money(data.avg_satang || 0)} ต่อรายการ</span></div>
            </div>`;
          }
        }

        const kpiHtml = wbWidgets.kpis ? `<div class="wb-kpi-grid">
          <div class="wb-kpi-box">
            <div class="wb-kpi-label">ยอดยืนยันวันนี้ (${esc(data.today_date)})</div>
            <div class="wb-kpi-val gold" id="wb-kpi-today-amount">${esc(money(data.today_confirmed_satang || 0))}</div>
            <div class="wb-kpi-sub">${num(data.today_confirmed_count || 0)} รายการวันนี้</div>
          </div>
          <div class="wb-kpi-box">
            <div class="wb-kpi-label">ผู้มีจิตศรัทธาร่วมบริจาค</div>
            <div class="wb-kpi-val">${num(data.unique_donors || 0)} ท่าน</div>
            <div class="wb-kpi-sub">จาก ${num(data.confirmed_count || 0)} บิลยืนยัน</div>
          </div>
          <div class="wb-kpi-box">
            <div class="wb-kpi-label">ค่าเฉลี่ยต่อรายการ</div>
            <div class="wb-kpi-val">${esc(money(data.avg_satang || 0))}</div>
            <div class="wb-kpi-sub">จากยอดที่ยืนยันแล้ว</div>
          </div>
          <div class="wb-kpi-box">
            <div class="wb-kpi-label">พื้นที่ร่วมบริจาคทั่วไทย</div>
            <div class="wb-kpi-val">${num(Object.keys(data.province_amounts || {}).length)} จังหวัด</div>
            <div class="wb-kpi-sub">จาก 77 จังหวัดทั่วประเทศ</div>
          </div>
        </div>` : '';

        panels.push(`<section class="wb-card wb-hero-card">
          <div>
            <div class="wb-camp-tag">${wbScope === 'today' ? `LIVE TODAY · ประจำวันที่ ${esc(data.today_date)}` : 'CAMPAIGN LIVE FUNDRAISING'}</div>
            <h2 class="wb-camp-name">${esc(sel.name)}</h2>
          </div>
          ${wbWidgets.hero ? `<div class="wb-hero-amount-wrap">
            <div class="wb-hero-caption">${wbScope === 'today' ? 'ยอดบริจาคที่ยืนยันแล้วเฉพาะวันนี้' : 'ยอดบริจาคสะสมที่ยืนยันแล้ว'}</div>
            <div class="wb-hero-amount" id="wb-hero-amount">${esc(money(displayedSatang))}</div>
          </div>` : ''}
          ${goalHtml}
          ${kpiHtml}
        </section>`);
      }

      // 2. Map & Province Leaderboard Panels
      const activeProvCnt = Object.keys(data.province_amounts || {}).length;
      const pulseNote = pulseProvince ? `ล่าสุด: จ.${pulseProvince}` : `รวม ${num(activeProvCnt)} จังหวัด`;

      if(splitGeoCards){
        panels.push(`<section class="wb-card wb-map-card">
          <div class="wb-card-head"><h3>🗺️ แผนที่ผู้ร่วมบุญทั่วไทย (77 จังหวัด)</h3><small>${esc(pulseNote)}</small></div>
          <div class="wb-map-box wb-map-tall" id="wb-interactive-map-box">${buildMapSvgMarkup(data, true)}</div>
          ${buildMapFooterHtml(activeProvCnt)}
        </section>`);
        panels.push(buildExpandedRankingCard(data, false));
      } else if(wbWidgets.map && wbWidgets.ranking){
        panels.push(`<section class="wb-card wb-map-card">
          <div>
            <div class="wb-card-head"><h3>🗺️ พื้นที่ผู้ร่วมบุญทั่วไทย</h3><small>${esc(pulseNote)}</small></div>
            <div class="wb-map-box" id="wb-interactive-map-box">${buildMapSvgMarkup(data, false)}</div>
            ${buildMapFooterHtml(activeProvCnt)}
          </div>
          <div>
            <div class="wb-card-head"><h3>🏆 อันดับจังหวัดสูงสุด (Top 5)</h3></div>
            <div class="wb-top-prov-list">${buildCompactRankingHtml(data, 5)}</div>
          </div>
        </section>`);
      } else if(wbWidgets.map){
        panels.push(`<section class="wb-card wb-map-card">
          <div class="wb-card-head"><h3>🗺️ แผนที่ผู้ร่วมบุญทั่วไทย (77 จังหวัด)</h3><small>${esc(pulseNote)}</small></div>
          <div class="wb-map-box wb-map-tall" id="wb-interactive-map-box">${buildMapSvgMarkup(data, true)}</div>
          ${buildMapFooterHtml(activeProvCnt)}
        </section>`);
      } else if(wbWidgets.ranking){
        const isSoloRanking = !hasHeroCard && !wbWidgets.feed;
        panels.push(buildExpandedRankingCard(data, isSoloRanking));
      }

      // 3. Live Feed Panel
      if(wbWidgets.feed){
        const isSoloFeed = panels.length === 0;
        const items = data.recent_feed || [];
        const feedHtml = items.length ? items.map(item => {
          const isNew = highlightedIds.has(item.id);
          const who = strictPrivacy
            ? `ผู้มีจิตศรัทธา${item.phone_masked ? ' (' + item.phone_masked + ')' : ''}`
            : item.donor_short;
          return `<div class="wb-feed-item ${isNew ? 'is-new' : ''}">
            <div class="wb-feed-left">
              <div class="wb-feed-donor">
                <span>${esc(who)}</span>
                ${item.province ? `<span class="wb-feed-prov">จ.${esc(item.province)}</span>` : ''}
                ${item.distribution_label ? `<span class="wb-feed-dist">${esc(item.distribution_label)}</span>` : ''}
              </div>
              <div class="wb-feed-sub">${esc(item.campaign_name)}${!strictPrivacy && item.phone_masked ? ` · ${esc(item.phone_masked)}` : ''}</div>
            </div>
            <div class="wb-feed-right">
              <strong class="wb-feed-amt">+${esc(money(item.amount_satang))}</strong>
              <span class="wb-feed-time">${esc(item.time_label || item.donated_at || '')}</span>
            </div>
          </div>`;
        }).join('') : '<div class="empty">ยังไม่มีรายการบริจาคที่ยืนยันในช่วงเวลานี้</div>';

        panels.push(`<section class="wb-card">
          <div class="wb-card-head">
            <h3>♥ รายการร่วมบริจาคล่าสุด${isSoloFeed ? ` · ${esc(sel.name)}` : ''}</h3>
            <small>อัปเดต ${esc(data.server_time || '')} น.</small>
          </div>
          <div class="wb-feed-list ${isSoloFeed ? 'wb-feed-solo' : ''}" id="wb-feed-scroll-box">${feedHtml}</div>
        </section>`);
      }

      const colCount = Math.min(3, Math.max(1, panels.length));
      dynGridEl.className = `wb-grid cols-${colCount}${isInitial ? ' wb-enter' : ''}`;
      dynGridEl.innerHTML = panels.join('');
      if(isInitial){
        requestAnimationFrame(() => {
          dynGridEl.querySelectorAll('[data-wb-bar-pct]').forEach(barEl => {
            barEl.className = `w-pct-${barEl.dataset.wbBarPct}`;
          });
        });
        setTimeout(() => dynGridEl.classList.remove('wb-enter'), 1050);
      }

      const newFeedBox = $('#wb-feed-scroll-box');
      if(newFeedBox && prevFeedScroll > 0 && !isInitial){
        newFeedBox.scrollTop = prevFeedScroll;
      }

      // Wire interactive zoom/pan/hover on map panel
      const mapBox = $('#wb-interactive-map-box');
      const liveSvg = $('#wb-live-svg');
      if(mapBox && liveSvg){
        const applyWbCam = () => {
          wbMapCam.w = Math.max(baseMapW / 8, Math.min(baseMapW, wbMapCam.w));
          wbMapCam.h = wbMapCam.w * (baseMapH / baseMapW);
          wbMapCam.x = Math.max(baseMapX - wbMapCam.w * 0.25, Math.min(baseMapX + baseMapW - wbMapCam.w * 0.75, wbMapCam.x));
          wbMapCam.y = Math.max(baseMapY - wbMapCam.h * 0.25, Math.min(baseMapY + baseMapH - wbMapCam.h * 0.75, wbMapCam.y));
          liveSvg.setAttribute('viewBox', `${wbMapCam.x.toFixed(1)} ${wbMapCam.y.toFixed(1)} ${wbMapCam.w.toFixed(1)} ${wbMapCam.h.toFixed(1)}`);
        };
        const zoomWb = (factor, ax = wbMapCam.x + wbMapCam.w / 2, ay = wbMapCam.y + wbMapCam.h / 2) => {
          const nw = Math.max(baseMapW / 8, Math.min(baseMapW, wbMapCam.w * factor));
          const nh = nw * (baseMapH / baseMapW);
          const rx = (ax - wbMapCam.x) / wbMapCam.w;
          const ry = (ay - wbMapCam.y) / wbMapCam.h;
          wbMapCam.w = nw; wbMapCam.h = nh;
          wbMapCam.x = ax - rx * nw; wbMapCam.y = ay - ry * nh;
          applyWbCam();
        };
        $('#wb-map-zin')?.addEventListener('click', () => zoomWb(0.72));
        $('#wb-map-zout')?.addEventListener('click', () => zoomWb(1.38));
        $('#wb-map-zreset')?.addEventListener('click', () => {
          wbMapCam = { x: baseMapX, y: baseMapY, w: baseMapW, h: baseMapH };
          applyWbCam();
        });
        mapBox.addEventListener('wheel', e => {
          e.preventDefault();
          const rect = liveSvg.getBoundingClientRect();
          const px = (e.clientX - rect.left) / Math.max(1, rect.width);
          const py = (e.clientY - rect.top) / Math.max(1, rect.height);
          zoomWb(e.deltaY < 0 ? 0.8 : 1.25, wbMapCam.x + px * wbMapCam.w, wbMapCam.y + py * wbMapCam.h);
        }, { passive: false });

        let drag = null;
        mapBox.addEventListener('pointerdown', e => {
          if(e.target.closest('.wb-map-controls') || e.button !== 0) return;
          drag = { id: e.pointerId, sx: e.clientX, sy: e.clientY, cx: wbMapCam.x, cy: wbMapCam.y, cap: false };
        });
        mapBox.addEventListener('pointermove', e => {
          if(!drag || e.pointerId !== drag.id) return;
          const dx = e.clientX - drag.sx, dy = e.clientY - drag.sy;
          if(!drag.cap && (Math.abs(dx) > 4 || Math.abs(dy) > 4)){
            drag.cap = true;
            isMapDragging = true;
            mapBox.classList.add('dragging');
            try{ mapBox.setPointerCapture(e.pointerId); }catch(_){}
          }
          if(!drag.cap) return;
          const rect = liveSvg.getBoundingClientRect();
          wbMapCam.x = drag.cx - (dx / Math.max(1, rect.width)) * wbMapCam.w;
          wbMapCam.y = drag.cy - (dy / Math.max(1, rect.height)) * wbMapCam.h;
          applyWbCam();
        });
        const stopDrag = e => {
          if(drag?.cap){ try{ mapBox.releasePointerCapture(e.pointerId); }catch(_){} }
          drag = null;
          isMapDragging = false;
          mapBox.classList.remove('dragging');
        };
        mapBox.addEventListener('pointerup', stopDrag);
        mapBox.addEventListener('pointercancel', stopDrag);

        const hoverPill = $('#wb-map-hover-pill');
        mapBox.querySelectorAll('[data-wb-prov]').forEach(pEl => {
          const updateInspect = () => {
            wbHoveredProv = pEl.dataset.wbProv;
            if(hoverPill){
              const amt = Number((data.province_amounts || {})[wbHoveredProv] || 0);
              hoverPill.innerHTML = `<span>📍 จ.${esc(wbHoveredProv)}</span><strong>${esc(money(amt))}</strong>`;
            }
          };
          pEl.addEventListener('mouseenter', updateInspect);
          pEl.addEventListener('click', updateInspect);
        });
      }

      if(isInitial){
        const tot = Number(data.confirmed_satang || 0);
        const heroEl = $('#wb-hero-amount');
        if(heroEl) rollMoneyElement(heroEl, 0, tot, { duration: 1050, trackHero: true });
        else displayedSatang = tot;
        const soloTotalEl = $('#wb-solo-total-amount');
        if(soloTotalEl) rollMoneyElement(soloTotalEl, 0, tot, { duration: 1050 });
      }
    };

    renderWallboardData(initialData, true);

    // Poll every 5 seconds when visible
    let pollBusy = false;
    const pollNow = async (resetSeen = false) => {
      if(pollBusy || document.hidden) return;
      pollBusy = true;
      try{
        const prevTot = Number(currentData.confirmed_satang || 0);
        const next = await api('wallboard', { campaign_id: wbSelectedCampaign, scope: wbScope });
        if(!shellEl.isConnected) return;
        if(resetSeen){
          seenIds = new Set((next.recent_feed || []).map(x => x.id));
          highlightedIds.clear();
          pulseProvince = (next.recent_feed || []).find(x => x.province)?.province || (next.top_provinces?.[0]?.province || '');
          renderWallboardData(next, true);
        } else {
          const freshItems = (next.recent_feed || []).filter(x => x.id && !seenIds.has(x.id));
          let freshSum = 0;
          let newest = null;
          if(freshItems.length > 0){
            freshItems.forEach(x => {
              seenIds.add(x.id);
              highlightedIds.add(x.id);
              freshSum += Number(x.amount_satang || 0);
            });
            newest = freshItems[0];
            if(newest.province) pulseProvince = newest.province;
            if(soundOn) playBroadcastChime();
            showCelebration(newest);
          }
          renderWallboardData(next, false);
          const nextTot = Number(next.confirmed_satang || 0);
          const delta = nextTot > prevTot ? (nextTot - prevTot) : freshSum;
          if(delta > 0){
            triggerMoneyInAnimation(delta, newest?.province || pulseProvince);
          }
        }
      }catch(_){}
      finally{ pollBusy = false; }
    };

    const pollTimer = setInterval(() => pollNow(false), 5000);
    const onVisChange = () => { if(!document.hidden) pollNow(false); };
    document.addEventListener('visibilitychange', onVisChange);

    // Auto-Rotate Playlist Engine & Custom Widget Popover Wiring
    let playlistIdx = 0;
    let slideStartedAt = performance.now();
    const autoplayBtn = $('#wb-autoplay-btn');
    const plBarEl = $('#wb-playlist-bar');
    const plFillEl = $('#wb-playlist-fill');

    const getEnabledPlaylistSteps = () => wbPlaylist.steps.filter(s => s.enabled && scenePresets[s.key]);

    const switchSceneAnimated = (presetKey, animateFade = true) => {
      const p = scenePresets[presetKey];
      if(!p || isSceneTransitioning) return;
      if(!animateFade){
        wbWidgets = { ...wbWidgets, ...p };
        saveWidgets();
        renderWallboardData(currentData, true);
        return;
      }
      isSceneTransitioning = true;
      if(dynGridEl) dynGridEl.classList.add('wb-scene-out');
      setTimeout(() => {
        wbWidgets = { ...wbWidgets, ...p };
        saveWidgets();
        if(dynGridEl) dynGridEl.classList.remove('wb-scene-out');
        renderWallboardData(currentData, true);
        isSceneTransitioning = false;
      }, 210);
    };

    const applySlideAtIndex = (idx, animateFade = true) => {
      const activeSteps = getEnabledPlaylistSteps();
      if(!activeSteps.length) return;
      playlistIdx = ((idx % activeSteps.length) + activeSteps.length) % activeSteps.length;
      const step = activeSteps[playlistIdx];
      slideStartedAt = performance.now();
      switchSceneAnimated(step.key, animateFade);
    };

    const syncAutoplayUI = (remainSec = null) => {
      if(autoplayBtn){
        autoplayBtn.classList.toggle('active', wbPlaylist.playing);
        autoplayBtn.textContent = wbPlaylist.playing
          ? `⏸ กำลังสลับหน้า${remainSec !== null ? ` (${remainSec} วิ)` : ''}`
          : '▶ สลับหน้าอัตโนมัติ';
      }
      plBarEl?.classList.toggle('hidden', !wbPlaylist.playing);
      if(!wbPlaylist.playing && plFillEl) plFillEl.className = 'w-pct-0';
    };

    if(wbPlaylist.playing){
      const activeSteps = getEnabledPlaylistSteps();
      if(activeSteps.length >= 1){
        const curKey = detectActivePreset();
        const foundIdx = activeSteps.findIndex(s => s.key === curKey);
        applySlideAtIndex(foundIdx >= 0 ? foundIdx : 0, false);
      } else {
        wbPlaylist.playing = false;
      }
    }
    syncAutoplayUI();

    const playlistTimer = setInterval(() => {
      if(!wbPlaylist.playing || document.hidden || !shellEl.isConnected || isMapDragging || isSceneTransitioning) return;
      const activeSteps = getEnabledPlaylistSteps();
      if(!activeSteps.length){
        wbPlaylist.playing = false;
        savePlaylist();
        syncAutoplayUI();
        return;
      }
      if(playlistIdx >= activeSteps.length) playlistIdx = 0;
      const curStep = activeSteps[playlistIdx];
      const durMs = Math.max(2000, (Number(curStep.seconds) || 5) * 1000);
      const elapsed = performance.now() - slideStartedAt;
      const pct = Math.min(100, Math.max(0, Math.round((elapsed / durMs) * 100)));
      const remain = Math.max(1, Math.ceil((durMs - elapsed) / 1000));
      if(plFillEl) plFillEl.className = `w-pct-${pct}`;
      syncAutoplayUI(remain);
      if(elapsed >= durMs){
        applySlideAtIndex(playlistIdx + 1, true);
      }
    }, 250);

    autoplayBtn?.addEventListener('click', () => {
      const activeSteps = getEnabledPlaylistSteps();
      if(!wbPlaylist.playing && activeSteps.length < 2){
        toast('กรุณาติ๊กเลือกอย่างน้อย 2 หน้าในเมนู "⏱ ตั้งเวลาสลับ"', true);
        $('#wb-playlist-popover')?.classList.remove('hidden');
        return;
      }
      wbPlaylist.playing = !wbPlaylist.playing;
      savePlaylist();
      if(wbPlaylist.playing){
        const curKey = detectActivePreset();
        const foundIdx = activeSteps.findIndex(s => s.key === curKey);
        applySlideAtIndex(foundIdx >= 0 ? foundIdx : 0, true);
      }
      syncAutoplayUI();
    });

    const plBtn = $('#wb-playlist-btn');
    const plPopover = $('#wb-playlist-popover');
    const alignPopoverInView = (btnEl, popEl) => {
      if(!btnEl || !popEl) return;
      const shellRect = shellEl.getBoundingClientRect();
      const btnRect = btnEl.getBoundingClientRect();
      const spaceFromShellLeft = btnRect.right - shellRect.left;
      popEl.classList.toggle('align-left', spaceFromShellLeft < 390);
    };
    plBtn?.addEventListener('click', e => {
      e.stopPropagation();
      $('#wb-widget-popover')?.classList.add('hidden');
      alignPopoverInView(plBtn, plPopover);
      plPopover?.classList.toggle('hidden');
    });

    shellEl.querySelectorAll('[data-pl-chk]').forEach(chk => {
      chk.addEventListener('change', () => {
        const st = wbPlaylist.steps.find(x => x.key === chk.dataset.plChk);
        if(!st) return;
        st.enabled = chk.checked;
        if(getEnabledPlaylistSteps().length === 0){
          st.enabled = true;
          chk.checked = true;
          toast('ต้องเปิดไว้อย่างน้อย 1 หน้าในรายการสลับอัตโนมัติ', true);
          return;
        }
        savePlaylist();
        slideStartedAt = performance.now();
      });
    });

    shellEl.querySelectorAll('[data-pl-sec]').forEach(inp => {
      inp.addEventListener('change', () => {
        const st = wbPlaylist.steps.find(x => x.key === inp.dataset.plSec);
        if(!st) return;
        const val = Math.max(2, Math.min(300, parseInt(inp.value, 10) || st.seconds));
        inp.value = String(val);
        st.seconds = val;
        savePlaylist();
      });
    });

    shellEl.querySelectorAll('[data-wb-preset]').forEach(btn => {
      btn.addEventListener('click', () => {
        const key = btn.dataset.wbPreset;
        if(wbPlaylist.playing){
          wbPlaylist.playing = false;
          savePlaylist();
          syncAutoplayUI();
        }
        if(detectActivePreset() === key) return;
        switchSceneAnimated(key);
      });
    });

    const pickerBtn = $('#wb-picker-btn');
    const popoverEl = $('#wb-widget-popover');
    pickerBtn?.addEventListener('click', e => {
      e.stopPropagation();
      plPopover?.classList.add('hidden');
      alignPopoverInView(pickerBtn, popoverEl);
      popoverEl?.classList.toggle('hidden');
    });
    const onDocClick = e => {
      if(popoverEl && !popoverEl.classList.contains('hidden') && !e.target.closest('#wb-picker-wrap')){
        popoverEl.classList.add('hidden');
      }
      if(plPopover && !plPopover.classList.contains('hidden') && !e.target.closest('#wb-playlist-wrap')){
        plPopover.classList.add('hidden');
      }
    };
    document.addEventListener('click', onDocClick);

    shellEl.querySelectorAll('[data-wb-wchk]').forEach(chk => {
      chk.addEventListener('change', () => {
        const key = chk.dataset.wbWchk;
        wbWidgets[key] = chk.checked;
        if(!wbWidgets.hero && !wbWidgets.goal && !wbWidgets.kpis && !wbWidgets.map && !wbWidgets.ranking && !wbWidgets.feed){
          wbWidgets[key] = true;
          chk.checked = true;
          toast('ต้องเปิดแสดงผลอย่างน้อย 1 ส่วนบนหน้าจอ LIVE', true);
          return;
        }
        if(wbPlaylist.playing && key !== 'celebrate'){
          wbPlaylist.playing = false;
          savePlaylist();
          syncAutoplayUI();
        }
        saveWidgets();
        renderWallboardData(currentData, true);
      });
    });

    $('#wb-clean-chrome-btn')?.addEventListener('click', () => {
      wbWidgets.cleanChrome = true;
      saveWidgets();
      syncControlsState();
      toast('ซ่อนแถบเมนูแล้ว (เลื่อนเมาส์ไปมุมขวาบนแล้วกด "⚙ ตั้งค่าจอ LIVE" เพื่อเปิดแถบเมนูกลับ)');
    });
    $('#wb-restore-chrome-btn')?.addEventListener('click', () => {
      wbWidgets.cleanChrome = false;
      saveWidgets();
      syncControlsState();
    });

    // Controls wiring
    campSelectEl?.addEventListener('change', e => {
      wbSelectedCampaign = e.target.value;
      pollNow(true);
    });

    shellEl.querySelectorAll('[data-wb-scope]').forEach(b => {
      b.onclick = () => {
        wbScope = b.dataset.wbScope;
        shellEl.querySelectorAll('[data-wb-scope]').forEach(x => x.classList.toggle('active', x.dataset.wbScope === wbScope));
        pollNow(true);
      };
    });

    const soundBtn = $('#wb-sound-btn');
    soundBtn?.addEventListener('click', () => {
      soundOn = !soundOn;
      localStorage.setItem('wb-sound', soundOn ? '1' : '0');
      soundBtn.classList.toggle('active', soundOn);
      soundBtn.textContent = soundOn ? '🔔 เสียงเปิด' : '🔕 ปิดเสียง';
      if(soundOn) playBroadcastChime();
    });

    const privBtn = $('#wb-privacy-btn');
    privBtn?.addEventListener('click', () => {
      strictPrivacy = !strictPrivacy;
      localStorage.setItem('wb-privacy', strictPrivacy ? '1' : '0');
      privBtn.classList.toggle('active', strictPrivacy);
      privBtn.textContent = strictPrivacy ? '👁 ซ่อนชื่อทั้งหมด' : '👁 แสดงชื่อย่อ';
      renderWallboardData(currentData, true);
    });

    $('#wb-test-alert-btn')?.addEventListener('click', () => {
      if(soundOn) playBroadcastChime();
      const sample = currentData.recent_feed?.[0] || {
        id: 'test_don',
        donor_short: 'คุณอับดุลเลาะห์ มี.',
        province: currentData.top_provinces?.[0]?.province || 'ปัตตานี',
        campaign_name: currentData.selected_campaign?.name || 'โครงการระดมทุน',
        amount_satang: 100000
      };
      if(sample.id) highlightedIds.add(sample.id);
      if(sample.province) pulseProvince = sample.province;
      showCelebration(sample);
      renderWallboardData(currentData, false);
      triggerMoneyInAnimation(sample.amount_satang || 100000, sample.province || pulseProvince);
    });

    // Fullscreen + Screen Wake Lock + Idle Control Dimming
    let idleTimer = null;
    const bumpActivity = () => {
      shellEl.classList.remove('wb-idle-controls');
      if(idleTimer) clearTimeout(idleTimer);
      const isFs = document.fullscreenElement === shellEl || shellEl.classList.contains('wb-fixed-fullscreen') || wbWidgets.cleanChrome;
      if(isFs){
        idleTimer = setTimeout(() => shellEl.classList.add('wb-idle-controls'), 4000);
      }
    };
    shellEl.addEventListener('mousemove', bumpActivity);

    const requestWakeLock = async () => {
      try{
        if('wakeLock' in navigator && !wakeLockSentinel){
          wakeLockSentinel = await navigator.wakeLock.request('screen');
        }
      }catch(_){}
    };
    requestWakeLock();

    const fsBtn = $('#wb-fullscreen-btn');
    const syncFsButton = () => {
      const isFs = document.fullscreenElement === shellEl || shellEl.classList.contains('wb-fixed-fullscreen');
      if(fsBtn) fsBtn.textContent = isFs ? '✕ ออกจากเต็มจอ' : '⛶ เต็มจอทีวี';
      if(!isFs && !wbWidgets.cleanChrome) shellEl.classList.remove('wb-idle-controls');
      else bumpActivity();
    };
    document.addEventListener('fullscreenchange', syncFsButton);

    fsBtn?.addEventListener('click', async () => {
      const isNativeFs = document.fullscreenElement === shellEl;
      const isCssFs = shellEl.classList.contains('wb-fixed-fullscreen');
      if(isNativeFs){
        await document.exitFullscreen().catch(() => {});
      } else if(isCssFs){
        shellEl.classList.remove('wb-fixed-fullscreen');
        syncFsButton();
      } else if(shellEl.requestFullscreen){
        try{
          await shellEl.requestFullscreen();
        }catch(_){
          shellEl.classList.add('wb-fixed-fullscreen');
          syncFsButton();
        }
      } else {
        shellEl.classList.add('wb-fixed-fullscreen');
        syncFsButton();
      }
    });

    wbCleanupFn = () => {
      clearInterval(clockTimer);
      clearInterval(pollTimer);
      clearInterval(playlistTimer);
      if(celebrateTimer) clearTimeout(celebrateTimer);
      if(idleTimer) clearTimeout(idleTimer);
      if(animFrame) cancelAnimationFrame(animFrame);
      document.removeEventListener('visibilitychange', onVisChange);
      document.removeEventListener('fullscreenchange', syncFsButton);
      document.removeEventListener('click', onDocClick);
      if(wakeLockSentinel){
        wakeLockSentinel.release().catch(() => {});
        wakeLockSentinel = null;
      }
    };
  }
  async function optionNames(module){
    if(state.options[module])return state.options[module];
    const result=await api('options',{module});const names={};const items={};
    for(const item of result.items||[]){names[item.id]=item.name;items[item.id]=item;}
    state.options[module]=names;state.optionItems[module]=items;return names;
  }
  function pillClass(value){
    const success=['active','confirmed','confirmed_call','self_pickup','delivered','called','done','resolved','published','1'];
    const danger=['cancelled','closed','returned','unreachable','wrong_number','urgent','0'];
    const info=['shipped','progress','callback','review','contacting'];
    return success.includes(String(value))?'green':danger.includes(String(value))?'red':info.includes(String(value))?'blue':'yellow';
  }
  function humanValue(column,value,field,row=null,module=null,canWrite=false){
    if(module==='donations' && column==='contact_phone'){
      const con=row?.contact_id?(state.optionItems?.contacts?.[row.contact_id]||null):null;
      const phone=row?.contact_phone||con?.phone||'';
      const name=row?.contact_name||con?.name||state.options.contacts?.[row?.contact_id]||'—';
      const phoneHtml=phone?`<a href="tel:${esc(phone)}" title="คลิกเพื่อโทร">${esc(phone)}</a>`:'<span class="cell-muted">ไม่ระบุเบอร์</span>';
      return `<div class="cell-stack"><div class="cell-stack-main">${phoneHtml}</div><div class="cell-stack-sub" title="${esc(name)}">${esc(name)}</div></div>`;
    }
    if(module==='tasks' && row){
      if(column==='cc_donor'){
        const name=row.contact_name || (row.contact_id?(state.options.contacts?.[row.contact_id]||''):'') || 'ผู้บริจาค';
        const phone=row.contact_phone || (row.contact_id?(state.optionItems?.contacts?.[row.contact_id]?.phone||''):'');
        const phoneHtml=phone?`<a class="cc-tel-link" href="tel:${esc(phone)}" title="คลิกเพื่อโทรออก">📞 ${esc(phone)}</a>`:`<span class="cc-tag warn">ไม่มีเบอร์โทร</span>`;
        return `<div class="cc-donor-cell"><span class="cc-donor-name">${esc(name)}</span>${phoneHtml}</div>`;
      }
      if(column==='cc_detail'){
        const badges=[];
        const isDoneRow=row.status==='done'||row.status==='unreachable';
        if(row.is_returned){
          badges.push(`<span class="cc-tag red">📦 พัสดุตีกลับ (ต้องโทรขอที่อยู่จัดส่งใหม่)</span>`);
          if(row.shipment_tracking_no)badges.push(`<span class="cc-tag muted">เลขเดิม: ${esc(row.shipment_tracking_no)}</span>`);
        }
        if(row.missing_address)badges.push(`<span class="cc-tag warn">📍 ขาดที่อยู่จัดส่ง</span>`);
        else if(isDoneRow && row.contact_province)badges.push(`<span class="cc-tag ok">📍 จ.${esc(row.contact_province)}</span>`);

        if(row.missing_hadeeya)badges.push(`<span class="cc-tag warn">🎁 รอถามฮาดียะห์</span>`);
        else if(row.hadeeya_name && !['none','no_hadeeya'].includes(row.hadeeya_status)){
          badges.push(`<span class="cc-tag gift">🎁 ${esc(row.hadeeya_name)}${Number(row.hadeeya_qty||1)>1?` ×${num(row.hadeeya_qty)}`:''}</span>`);
        } else if(isDoneRow && row.hadeeya_status==='self_pickup'){
          badges.push(`<span class="cc-tag ok">🏪 มารับเอง</span>`);
        } else if(isDoneRow && ['none','no_hadeeya'].includes(row.hadeeya_status)){
          badges.push(`<span class="cc-tag muted">ไม่รับฮาดียะห์</span>`);
        }

        const mainLine=row.donation_amount_satang
          ? `<strong>${money(row.donation_amount_satang)}</strong>${row.campaign_name?` · ${esc(row.campaign_name)}`:''}`
          : esc(String(row.title||'งานติดตาม'));
        return `<div class="cc-info-main">${mainLine}</div>${badges.length?`<div class="cc-row-badges">${badges.join('')}</div>`:''}`;
      }
      if(column==='cc_status'){
        const st=String(row.status||'open');
        if(st==='callback'){
          const dStr=dateDisplay(row.due_date);
          return `<span class="pill blue">📅 นัดโทร ${esc(dStr)}</span>`;
        }
        if(st==='no_answer')return `<span class="pill yellow">📵 โทรไม่ติด</span>`;
        if(st==='done')return `<span class="pill green">✓ เสร็จสิ้น</span>`;
        if(st==='unreachable')return `<span class="pill red">⚠️ เบอร์ผิด</span>`;
        return `<span class="pill yellow">📞 ยังไม่โทร</span>`;
      }
    }
    if(column==='contact_phone'){
      const phone=row?.contact_phone||(row?.contact_id?(state.optionItems?.contacts?.[row.contact_id]?.phone||''):'');
      return phone?`<a href="tel:${esc(phone)}" title="คลิกเพื่อโทร">${esc(phone)}</a>`:'<span class="cell-muted">—</span>';
    }
    if(value===null||value===undefined||value==='')return '<span class="cell-muted">—</span>';
    if(['proof_file_id','cover_file_id'].includes(column))return `<a class="btn small" href="?api=file&id=${encodeURIComponent(value)}" target="_blank" rel="noopener">⇩ ดาวน์โหลดไฟล์</a>`;
    if(column==='created_at'||column==='updated_at')return esc(dateDisplay(value));
    if(module==='tasks' && column==='due_date'){
      const dStr=dateDisplay(value);
      if(row && !['done','unreachable'].includes(row.status) && /^\d{4}-\d\d-\d\d$/.test(dStr)){
        const today=fmtIsoDate(new Date());
        if(dStr<today){
          const diff=Math.max(1,Math.round((new Date(today)-new Date(dStr))/86400000));
          return `<span class="pill red" title="เลยกำหนดติดตามแล้ว">⚠️ เลยกำหนด (${num(diff)} วัน) · ${esc(dStr)}</span>`;
        }
        if(dStr===today)return `<span class="pill yellow" title="ต้องติดตามวันนี้">🔔 วันนี้ · ${esc(dStr)}</span>`;
      }
      return esc(dStr);
    }
    if(module==='campaigns' && column==='linked_hadeeya_count'){
      const cnt=Number(row?.linked_hadeeya_count??value??0);
      if(cnt>0){
        return `<button type="button" class="pill green camp-had-pill" data-camp-report="${esc(row.id)}" title="คลิกเพื่อดูรายงานสต็อกฮาดียะห์ของโครงการนี้">🎁 ${num(cnt)} รายการ</button>`;
      }
      return `<span class="pill">0 รายการ</span>`;
    }
    if(module==='inventory_moves' && row){
      if(column==='lot_display'){
        return `<span class="mov-lot-num">${esc(row.lot_display||value||'—')}</span>`;
      }
      if(column==='hadeeya_sku'){
        const sku=row.hadeeya_sku||value||'';
        return sku?`<span class="mov-sku">${esc(sku)}</span>`:'<span class="cell-muted">—</span>';
      }
      if(column==='hadeeya_id'){
        const hName=row.hadeeya_name||state.options.hadeeya?.[value]||String(value||'—');
        if(row.hadeeya_id){
          return `<button type="button" class="mov-hadeeya-link" data-view-hadeeya="${esc(row.hadeeya_id)}" title="คลิกเพื่อดูรายละเอียดฮาดียะห์">${esc(hName)}</button>`;
        }
        return `<span>${esc(hName)}</span>`;
      }
      if(column==='campaign_id'){
        const cName=row.campaign_name||(value?state.options.campaigns?.[value]:'')||'';
        return cName?`<span class="cell-trunc" title="${esc(cName)}">${esc(cName)}</span>`:'<span class="cell-muted">—</span>';
      }
      if(column==='movement'){
        const mv=String(value||'receive');
        if(mv==='issue')return `<span class="pill red">📤 จ่ายออก</span>`;
        if(mv==='adjust')return `<span class="pill blue">⚖️ ปรับยอด</span>`;
        return `<span class="pill green">📥 รับเข้า</span>`;
      }
      if(column==='move_date'){
        return `<span>${esc(dateDisplay(row.move_date||value||row.created_at))}</span>`;
      }
      if(column==='quantity'){
        const q=Number(value??0);
        const mv=String(row.movement||'receive');
        if(mv==='issue')return `<strong>-${num(q)}</strong>`;
        return `<strong>${num(q)}</strong>`;
      }
      if(column==='reason'){
        const note=String(value??'').trim();
        return note?`<span class="cell-trunc" title="${esc(note)}">${esc(note)}</span>`:'';
      }
    }
    if(module==='stock_lots' && column==='hadeeya_id'){
      const hName=row?.hadeeya_name||state.options.hadeeya?.[value]||String(value||'—');
      const sku=row?.hadeeya_sku||'';
      return `<div class="cell-stack"><div class="cell-stack-main" title="${esc(hName)}">${esc(hName)}</div>${sku?`<div class="cell-stack-sub">รหัส: ${esc(sku)}</div>`:''}</div>`;
    }
    if(module==='stock_lots' && (column==='received_qty'||column==='used_qty')){
      const q=Number(value??0);
      const totKey=column==='received_qty'?'received_total':'used_total';
      const tot=Number(row?.[totKey]??q);
      const sub=(state.stockCampaignId && tot!==q)?`<div class="cell-stack-sub">รวมทุกแคมเปญ: ${num(tot)}</div>`:'';
      return `<div class="cell-stack"><div class="cell-stack-main"><strong>${num(q)}</strong> ชิ้น</div>${sub}</div>`;
    }
    if(module==='stock_lots' && column==='quantity'){
      const q=Number(value||0);
      if(q<=0)return `<span class="pill red">⚠️ หมดสต็อก (0)</span>`;
      if(q<=5)return `<span class="pill yellow">⚡ ใกล้หมด (${num(q)} ชิ้น)</span>`;
      return `<span class="pill green">✓ ${num(q)} ชิ้น</span>`;
    }
    if(module==='shipments' && column==='tracking_no'){
      const courier=row?.delivery_company_id?state.optionItems?.delivery_companies?.[row.delivery_company_id]:null;
      const tpl=courier?.tracking_url||'';
      const url=tpl&&tpl.includes('{tracking}')?tpl.replace('{tracking}',encodeURIComponent(value)):`https://www.google.com/search?q=${encodeURIComponent(value)}`;
      return `<strong>${esc(value)}</strong> <a class="pill green" style="margin-left:5px;text-decoration:none" href="${esc(url)}" target="_blank" rel="noopener" title="คลิกเพื่อเช็กสถานะพัสดุ">↗ เช็กพัสดุ</a>`;
    }
    if(module==='donations' && column==='amount_satang'){
      const dStr=dateDisplay(row?.donated_at||row?.created_at);
      return `<div class="cell-stack"><div class="cell-stack-main">${money(value)}</div><div class="cell-stack-sub">${esc(dStr)}</div></div>`;
    }
    if(field?.type==='money')return `<strong>${money(value)}</strong>`;
    if(module==='contacts' && column==='legacy_id'){
      return `<span class="con-legacy-code">${esc(value)}</span>`;
    }
    if(module==='contacts' && column==='name'){
      return `<span class="cell-trunc con-name" title="${esc(value)}">${esc(value)}</span>`;
    }
    if(module==='contacts' && column==='phone'){
      return `<a class="con-phone-link" href="tel:${esc(value)}" title="คลิกเพื่อโทร">${esc(value)}</a>`;
    }
    if(module==='contacts' && column==='address'){
      return `<span class="cell-trunc addr" title="${esc(value)}">${esc(value)}</span>`;
    }
    if(module==='donations' && column==='campaign_id'){
      const cName=state.options.campaigns?.[value]||String(value).slice(0,23);
      return `<span class="cell-trunc" title="${esc(cName)}">${esc(cName)}</span>`;
    }
    if(module==='donations' && column==='hadeeya_id'){
      const items=Array.isArray(row?.hadeeya_items)&&row.hadeeya_items.length
        ?row.hadeeya_items
        :(value?[{hadeeya_id:value,qty:Math.max(1,Number(row?.hadeeya_qty||1))}]:[]);
      if(!items.length)return '<span class="cell-muted">—</span>';
      const resolveNm=hid=>state.options.hadeeya?.[hid]||String(hid).slice(0,23);
      const first=items[0];
      const firstNm=resolveNm(first.hadeeya_id);
      const firstQty=Math.max(1,Number(first.qty||1));
      if(items.length===1){
        const label=firstQty>1?`${firstNm} (×${num(firstQty)})`:firstNm;
        return `<span class="cell-trunc narrow" title="${esc(label)}">${esc(label)}</span>`;
      }
      const fullTooltip=items.map(it=>`${resolveNm(it.hadeeya_id)} ×${num(it.qty||1)}`).join(' · ');
      const totalQty=items.reduce((s,it)=>s+Math.max(1,Number(it.qty||1)),0);
      const leadLabel=firstQty>1?`${firstNm} (×${num(firstQty)})`:firstNm;
      return `<div class="cell-stack" title="${esc(fullTooltip)}"><div class="cell-stack-main cell-trunc narrow">${esc(leadLabel)}</div><div class="cell-stack-sub"><span class="pill green">+อีก ${num(items.length-1)} รายการ (รวม ${num(totalQty)} ชิ้น)</span></div></div>`;
    }
    if(field?.type==='relation'){
      if(field.module==='contacts' && row?.contact_name)return esc(row.contact_name);
      return esc(state.options[field.module]?.[value]||String(value).slice(0,23));
    }
    if(field?.type==='select'){
      let label=field.options?.[String(value)]||String(value);
      let cls=pillClass(value);
      if(module==='shipments' && column==='status'){
        const iconMap={preparing:'📦',shipped:'🚚',delivered:'✓',returned:'↺',cancelled:'✕'};
        const icon=iconMap[String(value)]||'•';
        return `<span class="pill ${cls}" style="font-size:11.5px;padding:5px 11px;gap:5px;font-weight:800;display:inline-flex;align-items:center">${icon} ${esc(label)}</span>`;
      }
      if(canWrite && row && module && ['status','active','priority','hadeeya_status'].includes(column)){
        return `<select class="status-pill-select ${cls}" data-quick-module="${esc(module)}" data-quick-id="${esc(row.id)}" data-quick-field="${esc(column)}" title="คลิกเพื่อเปลี่ยนสถานะทันที">${Object.entries(field.options).map(([k,v])=>`<option value="${esc(k)}" ${String(value)===k?'selected':''}>${esc(v)}</option>`).join('')}</select>`;
      }
      return `<span class="pill ${cls}">${esc(label)}</span>`;
    }
    return esc(String(value).length>45?String(value).slice(0,45)+'…':value);
  }
  function quickActionBtn(m,row,canWrite){
    if(!canWrite)return '';
    if(m==='tasks' && !['done','unreachable'].includes(row.status)){
      const callBtn=['open','no_answer','callback'].includes(row.status)?`<button class="btn small quick-act-btn" data-qact-id="${esc(row.id)}" data-qact-val="called" title="เปลี่ยนเป็นโทรแล้วทันที">📞 โทรแล้ว</button>`:'';
      return `${callBtn}<button class="btn small quick-act-btn" data-qact-id="${esc(row.id)}" data-qact-val="done" title="ทำเครื่องหมายว่าเสร็จสิ้นทันที">✓ เสร็จสิ้น</button>`;
    }
    if(m==='feedback' && row.status!=='resolved')return `<button class="btn small quick-act-btn" data-qact-id="${esc(row.id)}" data-qact-val="resolved" title="เปลี่ยนเป็นแก้ไขแล้วทันที">✓ แก้ไขแล้ว</button>`;
    if(m==='announcements' && row.status==='draft')return `<button class="btn small quick-act-btn" data-qact-id="${esc(row.id)}" data-qact-val="published" title="เผยแพร่ประกาศทันที">✦ เผยแพร่</button>`;
    return '';
  }
  const canDeleteModule=m=>{
    const role=state.user?.role;
    if(!role||state.modules[m]?.readonly)return false;
    if(role==='admin')return true;
    if(role==='manager')return roleAllows(m,true);
    if(role==='live'&&['contacts','donations'].includes(m))return true;
    return false;
  };
  function rowActionButtons(m,row,canWrite,allowDelete=false){
    const delBtn=allowDelete?`<button type="button" class="btn small danger" data-delete="${esc(row.id)}" data-ver="${esc(row.version??1)}" title="ลบรายการนี้">ลบ</button>`:'';
    if(m==='shipments'){
      const st=row.status||'preparing';
      let acts='';
      if(st==='preparing'){
        acts+=`<button type="button" class="btn small primary" data-print-shipment="${esc(row.id)}" title="พิมพ์ใบปะหน้าพัสดุสำหรับกล่องนี้">🖨 ป้ายส่งของ</button>`;
        if(canWrite){
          acts+=`<button type="button" class="btn small quick-act-btn" data-ship-dispatch="${esc(row.id)}" title="บันทึกเลขพัสดุและจัดส่ง">🚚 ส่งพัสดุ</button>`;
        }
      } else if(st==='shipped'){
        acts+=`<button type="button" class="btn small ghost" data-ship-notify="${esc(row.id)}" title="คัดลอกข้อความแจ้งผู้บริจาคทาง LINE / SMS" style="color:var(--accent-text);border-color:rgba(162,187,59,.4)">💬 แจ้งพัสดุ</button>`;
        if(canWrite){
          acts+=`<button type="button" class="btn small primary quick-act-btn" data-qact-id="${esc(row.id)}" data-qact-val="delivered" title="ผู้รับได้รับของเรียบร้อยแล้ว">✓ รับสำเร็จ</button>`;
          acts+=`<button type="button" class="btn small ghost" data-ship-return="${esc(row.id)}" title="พัสดุตีกลับ (คืนสต็อกเข้าคลัง)" style="color:#e05244">↺ ตีกลับ</button>`;
        }
      } else if(st==='delivered'){
        acts+=`<button type="button" class="btn small ghost" data-ship-notify="${esc(row.id)}" title="ดูหรือคัดลอกข้อความแจ้งพัสดุ">💬 ข้อความแจ้ง</button>`;
      }
      acts+=`<button class="btn small" data-view="${esc(row.id)}">ดูข้อมูล</button>`;
      if(canWrite && !['delivered','returned','cancelled'].includes(st)){
        acts+=`<button class="btn small ghost" data-edit="${esc(row.id)}" title="แก้ไขข้อมูล">แก้ไข</button>`;
      }
      return acts+delBtn;
    }
    if(m==='tasks'){
      if(!canWrite)return `<button class="btn small" data-view="${esc(row.id)}">ดูข้อมูล</button>`;
      const isDone=row.status==='done';
      const isWrong=row.status==='unreachable';
      return `<button type="button" class="btn ${isDone?'small ghost':'primary cc-open-btn'}" data-cc-open="${esc(row.id)}">${isDone?'แก้ไขข้อมูล':(isWrong?'✏️ แก้เบอร์ / บันทึกผล':'📞 โทร / บันทึกผล')}</button>${delBtn}`;
    }
    if(m==='campaigns'){
      return `${quickActionBtn(m,row,canWrite)}<button type="button" class="btn small" data-camp-report="${esc(row.id)}" title="เปิดรายงานสต็อกฮาดียะห์ของโครงการนี้">📊 ดูรายงาน</button>${canWrite?`<button type="button" class="btn small ghost" data-camp-link="${esc(row.id)}" title="จัดการรายการฮาดียะห์ที่ผูกกับโครงการ">🎁 ผูกฮาดียะห์</button>`:''}<button class="btn small" data-view="${esc(row.id)}">ดูข้อมูล</button>${canWrite?`<button class="btn small ghost" data-edit="${esc(row.id)}">แก้ไข</button>`:''}${delBtn}`;
    }
    return `${quickActionBtn(m,row,canWrite)}<button class="btn small" data-view="${esc(row.id)}">${m==='contacts'?'♙ โปรไฟล์ 360°':(m==='donations'?'ดู':'ดูข้อมูล')}</button>${canWrite?`<button class="btn small ghost" data-edit="${esc(row.id)}">แก้ไข</button>`:''}${delBtn}`;
  }
  async function updateQuickStatus(module,id,field,value,el=null){
    if(el)el.disabled=true;
    try{
      await api('quick-status',{},'POST',{module,id,field,value});
      if(module==='shipments')delete state.options.stock_lots;
      toast('อัปเดตสถานะเรียบร้อย');
      render();
    }catch(err){
      toast(err.message,true);
      render();
    }
  }
  async function recordsPage(){
    const m=state.module,schema=state.modules[m];
    const showDateFilter=['donations','shipments','inventory_moves','feedback'].includes(m);
    const statusFilterKey=schema.fields.status?'status':(schema.fields.hadeeya_status?'hadeeya_status':(schema.fields.movement?'movement':''));
    const r=await api('module',{
      module:m,q:state.q,page:state.page,limit:20,
      ...(m!=='tasks'&&state.status&&statusFilterKey?{[statusFilterKey]:state.status}:{}),
      ...((m==='stock_lots'||m==='inventory_moves')&&state.stockCampaignId?{campaign_id:state.stockCampaignId}:{}),
      ...(m==='tasks'&&state.taskQueue?{queue:state.taskQueue}:{}),
      ...(showDateFilter&&state.dateFrom?{date_from:state.dateFrom}:{}),
      ...(showDateFilter&&state.dateTo?{date_to:state.dateTo}:{})
    });
    state.table=r;
    for(const f of Object.values(schema.fields))if(f.type==='relation'&&(roleAllows(f.module)||f.module==='contacts'||f.module==='hadeeya'||f.module==='campaigns'))await optionNames(f.module).catch(()=>({}));
    if(m==='stock_lots'||m==='inventory_moves')await optionNames('campaigns').catch(()=>({}));
    const canWrite=roleAllows(m,true)&&!schema.readonly;
    const allowDelete=canDeleteModule(m);
    const actions=(m==='contacts'&&canWrite?btn('📥 นำเข้าข้อมูล (Import)','import-contacts')+' ':'')+((m==='hadeeya'||m==='stock_lots')&&roleAllows('hadeeya',true)?btn('📥 นำเข้า Hadeeya V2','import-hadeeya')+' ':'')+(m==='inventory_moves'&&roleAllows('inventory_moves',true)?btn('＋ รับเข้า / ปรับสต็อก','new-move','primary'):'')+(canWrite?btn(m==='tasks'?'＋ เพิ่มงานติดตาม':'＋ เพิ่มข้อมูล','new','primary'):'');
    let filter='';if(statusFilterKey&&schema.fields[statusFilterKey]?.options)filter=`<select class="filter-select" id="status-filter" aria-label="กรองสถานะ"><option value="">${m==='inventory_moves'?'ทุกประเภท':'ทุกสถานะ'}</option>${Object.entries(schema.fields[statusFilterKey].options).map(([k,v])=>`<option value="${esc(k)}" ${state.status===k?'selected':''}>${esc(v)}</option>`).join('')}</select>`;
    if(m==='stock_lots'||m==='inventory_moves'){
      const campEntries=Object.entries(state.options.campaigns||{});
      filter+=`<select class="filter-select stock-campaign-select" id="stock-campaign-filter" aria-label="เลือกแคมเปญ"><option value="">รวมทุกแคมเปญ</option>${campEntries.map(([cid,cname])=>`<option value="${esc(cid)}" ${state.stockCampaignId===cid?'selected':''}>${esc(cname)}</option>`).join('')}</select>${m==='stock_lots'?`<button type="button" class="btn primary" id="btn-show-stock-report">แสดงรายงาน</button>`:''}${state.stockCampaignId?`<button type="button" class="btn ghost small" id="btn-reset-stock-campaign">ล้างตัวกรอง</button>`:''}`;
    }
    const columns=m==='tasks'?['cc_donor','cc_detail','cc_status']:(schema.columns||['id','created_at']);
    const qc=r.queue_counts||{};
    const taskTabs=[
      ['open_all','📞 ต้องโทร',qc.open_all??0,''],
      ['returned','📦 พัสดุตีกลับ',qc.returned??0,(qc.returned>0?'danger':'')],
      ['retry','🔄 โทรซ้ำ / นัดโทรกลับ',qc.retry??0,''],
      ['wrong_number','⚠️ เบอร์ผิด',qc.wrong_number??0,(qc.wrong_number>0?'danger':'')],
      ['done','✓ โทรเสร็จแล้ว',qc.done??0,'']
    ];
    const taskQueueBar=(m==='tasks')?`<div class="cc-top-bar">
      <div class="cc-queue-tabs" role="tablist" aria-label="คิวงาน Call Center">
        ${taskTabs.map(([key,lbl,cnt,cntCls])=>`<button type="button" class="cc-queue-tab ${state.taskQueue===key?'active':''}" data-cc-queue="${key}">${esc(lbl)} <span class="cc-queue-count ${cntCls}">${num(cnt)}</span></button>`).join('')}
      </div>
      <div class="cc-search-wrap">
        <input id="search-records" class="search-input" type="search" value="${esc(state.q)}" placeholder="ค้นหาชื่อ หรือ เบอร์โทรผู้บริจาค…" aria-label="ค้นหา">
      </div>
    </div>`:'';
    const donationSummaryStrip=(m==='donations')?`<div class="filter-summary-strip">
      <div><strong>📊 สรุปยอดบริจาคตามตัวกรองปัจจุบัน</strong> <span class="muted">(${state.dateFrom||state.dateTo?`วันที่ ${esc(state.dateFrom||'เริ่มต้น')} ถึง ${esc(state.dateTo||'ปัจจุบัน')}`:'ทุกช่วงเวลา'})</span></div>
      <div class="filter-summary-metrics">
        <span>จำนวนรายการ: <strong>${num(r.total)}</strong> รายการ</span>
        <span>ยอดบริจาครวมทั้งหมด: <strong>${money(r.sum_total_satang||r.sum_confirmed_satang||0)}</strong></span>
      </div>
    </div>`:'';
    const shipmentBatchBar=(m==='shipments')?`<div class="shipment-batch-bar">
      <div class="batch-bar-left">
        <span class="batch-title">📦 <strong>จัดการพัสดุเป็นชุด:</strong></span>
        <span class="pill" id="batch-select-label">เลือกแล้ว 0 รายการ</span>
        <button type="button" class="btn small" id="btn-select-preparing" title="เลือกเฉพาะรายการค้างส่งในหน้านี้">⚡ เลือกรายการค้างส่งในหน้านี้</button>
        <button type="button" class="btn small ghost" id="btn-clear-selection">ล้างที่เลือก</button>
      </div>
      <div class="batch-bar-right">
        <button type="button" class="btn primary btn-batch-print" id="btn-batch-print" disabled title="เลือกรายการจากตารางแล้วสั่งพิมพ์พร้อมกัน">🖨 พิมพ์ใบปะหน้าชุดที่เลือก (<span id="batch-count-num">0</span>)</button>
        <button type="button" class="btn" id="btn-print-all-preparing" title="ดึงรายการที่สถานะ 'เตรียมจัดส่ง' ทั้งหมดในระบบมาพิมพ์ทันที">🏷 พิมพ์รายการค้างส่งทั้งหมดในระบบ</button>
      </div>
    </div>`:'';
    const rs=r.report_summary||null;
    const stockSummaryStrip=(m==='stock_lots'&&rs)?`<div class="filter-summary-strip">
      <div><strong>📊 รายงานสต็อกฮาดียะห์:</strong> <span>${esc(rs.campaign_name||'รวมทุกแคมเปญ')}</span></div>
      <div class="filter-summary-metrics">
        <span>รายการที่ผูก: <strong>${num(rs.total_items)}</strong> รายการ <span class="muted">(มีของพร้อมส่ง ${num(rs.positive_items)})</span></span>
        <span>รับเข้า: <strong>${num(rs.sum_received)}</strong> ชิ้น</span>
        <span>ใช้ไป: <strong>${num(rs.sum_used)}</strong> ชิ้น</span>
        <span>คงเหลือสุทธิ: <strong>${num(rs.sum_remaining)}</strong> ชิ้น</span>
      </div>
    </div>`:'';
    const ms=r.moves_summary||null;
    const movesSummaryStrip=(m==='inventory_moves'&&ms)?`<div class="filter-summary-strip">
      <div><strong>📦 ประวัติรับเข้าและเคลื่อนไหวสต็อก:</strong> <span>${esc(ms.campaign_name||'รวมทุกแคมเปญ')}</span></div>
      <div class="filter-summary-metrics">
        <span>จำนวนรายการ: <strong>${num(ms.total_moves)}</strong> รายการ</span>
        <span>รับเข้ารวม: <strong>${num(ms.receive_qty)}</strong> ชิ้น</span>
        ${ms.issue_qty>0?`<span>จ่ายออกรวม: <strong>${num(ms.issue_qty)}</strong> ชิ้น</span>`:''}
      </div>
    </div>`:'';
    const pageDesc=m==='tasks'?'คลิกที่รายชื่อเพื่อโทรสอบถาม บันทึกที่อยู่จัดส่ง และเลือกของฮาดียะห์ได้ในหน้าต่างเดียว':'จัดการข้อมูลพร้อมระบบค้นหาและบันทึกประวัติการเปลี่ยนแปลง';
    const toolbarHtml=m==='tasks'?'':`<div class="toolbar"><div class="toolbar-left"><input id="search-records" class="search-input" type="search" value="${esc(state.q)}" placeholder="ค้นหาชื่อ รหัส หรือรายละเอียด…" aria-label="ค้นหา">${filter}</div><div class="toolbar-right" style="display:flex;gap:8px">${roleAllows('reports')?btn('⇩ ส่งออก CSV','export'):''}</div></div>`;
    $('#page-content').innerHTML=header('MANAGEMENT / '+m.toUpperCase(),schema.label,pageDesc,actions)+
      (showDateFilter?renderDateFilterBar():'')+
      taskQueueBar+
      donationSummaryStrip+
      stockSummaryStrip+
      movesSummaryStrip+
      shipmentBatchBar+
      toolbarHtml+
      `<section class="panel table-panel"><div class="table-header"><div><h3>${m==='tasks'?'คิวรายชื่อผู้บริจาค':(m==='inventory_moves'?'ประวัติรับเข้า Lot ทั้งหมด':'รายการทั้งหมด')}</h3><p>พบ ${num(r.total)} รายการ</p></div><span class="pill">หน้า ${num(r.page)} / ${num(r.pages)}</span></div><div class="table-wrap"><table class="${m==='donations'?'donations-table':(m==='tasks'?'tasks-table':(m==='contacts'?'contacts-table':''))}"><thead><tr>${m==='shipments'?`<th class="cell-check"><input type="checkbox" id="chk-all-shipments" class="chk-header" title="เลือกทั้งหมดในหน้านี้" aria-label="เลือกทั้งหมด"></th>`:''}${columns.map(col=>{const donHdr=m==='donations'?{contact_phone:'เบอร์โทร / ผู้บริจาค',campaign_id:'โครงการ',amount_satang:'ยอดบริจาค / วันที่',hadeeya_id:'รายการฮาดียะห์',hadeeya_status:'สถานะ'}[col]:(m==='tasks'?{cc_donor:'ผู้บริจาค / เบอร์โทร',cc_detail:'ยอดบริจาค & สิ่งที่ต้องถาม',cc_status:'สถานะ'}[col]:(m==='contacts'?{legacy_id:'รหัสสมาชิก',name:'ชื่อ-นามสกุล',phone:'เบอร์โทรศัพท์',province:'จังหวัด',address:'ที่อยู่จัดส่ง'}[col]:(m==='campaigns'?{linked_hadeeya_count:'จำนวนฮาดียะห์ที่ผูกไว้'}[col]:(m==='stock_lots'?{received_qty:'รับเข้า',used_qty:'ใช้ไป',quantity:'คงเหลือในคลัง (ชิ้น)'}[col]:null))));return `<th>${esc(donHdr||schema.fields[col]?.label||({created_at:'วันที่สร้าง',updated_at:'อัปเดต',contact_phone:'เบอร์โทรศัพท์'}[col]||col))}</th>`;}).join('')}<th>จัดการ</th></tr></thead><tbody>${r.items.length?r.items.map(row=>`<tr class="${m==='tasks'&&canWrite?'cc-clickable-row':''}" ${m==='tasks'&&canWrite?`data-cc-row="${esc(row.id)}"`:''}>${m==='shipments'?`<td class="cell-check"><input type="checkbox" class="chk-ship-row" data-id="${esc(row.id)}" data-status="${esc(row.status||'')}" aria-label="เลือกรายการ ${esc(row.id)}"></td>`:''}${columns.map((col,i)=>`<td class="${i===0?'cell-primary':''}">${humanValue(col,row[col],schema.fields[col],row,m,canWrite)}</td>`).join('')}<td><div class="table-actions">${rowActionButtons(m,row,canWrite,allowDelete)}</div></td></tr>`).join(''):`<tr><td colspan="${columns.length+1+(m==='shipments'?1:0)}"><div class="empty"><div class="empty-icon">${m==='tasks'?'✓':'☷'}</div><h3>${m==='tasks'?'ไม่มีสายค้างในคิวนี้':'ไม่พบข้อมูล'}</h3><p>${m==='tasks'?'ผู้บริจาคในหมวดนี้ได้รับการติดต่อครบเรียบร้อยแล้ว':'ลองค้นหาด้วยคำอื่น ปรับช่วงวันที่ หรือเพิ่มรายการใหม่'}</p></div></td></tr>`}</tbody></table></div><div class="table-footer"><span>${r.total?`แสดง ${(r.page-1)*20+1}–${Math.min(r.total,r.page*20)} จาก ${num(r.total)}`:'ไม่มีรายการ'}</span><div class="pagination"><button id="prev-page" class="btn small" ${r.page<=1?'disabled':''}>ก่อนหน้า</button><button id="next-page" class="btn small" ${r.page>=r.pages?'disabled':''}>ถัดไป</button></div></div></section>`;
    if(showDateFilter)wireDateFilterBar();
    $('[data-action="new"]')?.addEventListener('click',()=>openForm(m));
    $('[data-action="new-move"]')?.addEventListener('click',()=>openMovement());
    $('[data-action="import-contacts"]')?.addEventListener('click',()=>openImportContactsModal());
    $('[data-action="import-hadeeya"]')?.addEventListener('click',()=>openImportHadeeyaModal());
    $('[data-action="export"]')?.addEventListener('click',()=>{
      const u=new URL(location.pathname,location.href);
      u.searchParams.set('api','export');u.searchParams.set('module',m);
      if(state.q)u.searchParams.set('q',state.q);
      if(state.status)u.searchParams.set('status',state.status);
      if((m==='stock_lots'||m==='inventory_moves')&&state.stockCampaignId)u.searchParams.set('campaign_id',state.stockCampaignId);
      if(showDateFilter&&state.dateFrom)u.searchParams.set('date_from',state.dateFrom);
      if(showDateFilter&&state.dateTo)u.searchParams.set('date_to',state.dateTo);
      location.href=u.toString();
    });
    $('#prev-page')?.addEventListener('click',()=>{state.page--;render();});$('#next-page')?.addEventListener('click',()=>{state.page++;render();});
    let debounce;$('#search-records')?.addEventListener('input',e=>{clearTimeout(debounce);const val=e.target.value;debounce=setTimeout(()=>{state.q=val;state.page=1;render();},370);});
    $('#status-filter')?.addEventListener('change',e=>{state.status=e.target.value;state.page=1;render();});
    $('#btn-show-stock-report')?.addEventListener('click',()=>{
      const sel=$('#stock-campaign-filter');
      state.stockCampaignId=sel?sel.value:'';
      state.page=1;
      const qs=state.stockCampaignId?`?module=${encodeURIComponent(m)}&campaign_id=${encodeURIComponent(state.stockCampaignId)}`:`?module=${encodeURIComponent(m)}`;
      history.replaceState({module:m,campaign_id:state.stockCampaignId},'',qs);
      render();
    });
    $('#stock-campaign-filter')?.addEventListener('change',e=>{
      state.stockCampaignId=e.target.value||'';
      state.page=1;
      const qs=state.stockCampaignId?`?module=${encodeURIComponent(m)}&campaign_id=${encodeURIComponent(state.stockCampaignId)}`:`?module=${encodeURIComponent(m)}`;
      history.replaceState({module:m,campaign_id:state.stockCampaignId},'',qs);
      render();
    });
    $('#btn-reset-stock-campaign')?.addEventListener('click',()=>{
      state.stockCampaignId='';state.q='';state.page=1;
      history.replaceState({module:m},'',`?module=${encodeURIComponent(m)}`);
      render();
    });
    document.querySelectorAll('[data-view-hadeeya]').forEach(b=>b.addEventListener('click',()=>viewRecord('hadeeya',b.dataset.viewHadeeya)));
    document.querySelectorAll('[data-camp-report]').forEach(b=>b.addEventListener('click',()=>openStockReportForCampaign(b.dataset.campReport)));
    document.querySelectorAll('[data-camp-link]').forEach(b=>b.addEventListener('click',()=>openCampaignHadeeyaModal(b.dataset.campLink)));
    document.querySelectorAll('[data-view]').forEach(b=>b.addEventListener('click',()=>viewRecord(m,b.dataset.view)));
    document.querySelectorAll('[data-edit]').forEach(b=>b.addEventListener('click',()=>openForm(m,b.dataset.edit)));
    document.querySelectorAll('[data-delete]').forEach(b=>b.addEventListener('click',async()=>{
      if(!confirm('ยืนยันการลบรายการนี้หรือไม่? (ระบบจะเก็บประวัติไว้เพื่อการตรวจสอบ)'))return;
      b.disabled=true;
      try{
        await api('record',{module:m,id:b.dataset.delete},'DELETE',{version:Number(b.dataset.ver||1)});
        delete state.options[m];delete state.optionItems[m];
        if(m==='shipments'){delete state.options.stock_lots;delete state.optionItems.stock_lots;}
        toast('ลบข้อมูลเรียบร้อย');
        render();
      }catch(err){
        b.disabled=false;
        toast(err.message,true);
      }
    }));
    document.querySelectorAll('[data-print-shipment]').forEach(b=>b.addEventListener('click',()=>openShippingLabels({id:b.dataset.printShipment})));
    document.querySelectorAll('[data-ship-dispatch]').forEach(b=>b.addEventListener('click',()=>openQuickDispatchModal(b.dataset.shipDispatch)));
    document.querySelectorAll('[data-ship-notify]').forEach(b=>b.addEventListener('click',()=>openTrackingNotifyModal(b.dataset.shipNotify)));
    document.querySelectorAll('[data-ship-return]').forEach(b=>b.addEventListener('click',()=>confirmReturnShipment(b.dataset.shipReturn)));
    document.querySelectorAll('[data-quick-id]').forEach(sel=>sel.addEventListener('change',e=>{
      updateQuickStatus(sel.dataset.quickModule,sel.dataset.quickId,sel.dataset.quickField,e.target.value,sel);
    }));
    document.querySelectorAll('[data-qact-id]').forEach(btn=>btn.addEventListener('click',()=>{
      updateQuickStatus(m,btn.dataset.qactId,'status',btn.dataset.qactVal,btn);
    }));
    document.querySelectorAll('[data-cc-queue]').forEach(tab=>tab.addEventListener('click',()=>{
      state.taskQueue=tab.dataset.ccQueue;
      state.page=1;
      render();
    }));
    document.querySelectorAll('[data-cc-open]').forEach(b=>b.addEventListener('click',e=>{
      e.stopPropagation();
      openCallCenterModal(b.dataset.ccOpen);
    }));
    document.querySelectorAll('[data-cc-row]').forEach(tr=>tr.addEventListener('click',e=>{
      if(e.target.closest('a,button,input,select'))return;
      openCallCenterModal(tr.dataset.ccRow);
    }));

    if(m==='shipments'){
      const chkAll=$('#chk-all-shipments');
      const getRowChecks=()=>document.querySelectorAll('.chk-ship-row');
      const batchPrintBtn=$('#btn-batch-print');
      const batchCountNum=$('#batch-count-num');
      const batchLabel=$('#batch-select-label');

      const updateBatchUI=()=>{
        const checkedBoxes=Array.from(getRowChecks()).filter(c=>c.checked);
        const count=checkedBoxes.length;
        if(batchCountNum)batchCountNum.textContent=count;
        if(batchLabel)batchLabel.textContent=`เลือกแล้ว ${count} รายการ`;
        if(batchPrintBtn)batchPrintBtn.disabled=(count===0);
        if(chkAll){
          const allBoxes=Array.from(getRowChecks());
          chkAll.checked=(allBoxes.length>0 && count===allBoxes.length);
          chkAll.indeterminate=(count>0 && count<allBoxes.length);
        }
      };

      chkAll?.addEventListener('change',e=>{
        getRowChecks().forEach(c=>{c.checked=e.target.checked;});
        updateBatchUI();
      });

      document.querySelectorAll('.chk-ship-row').forEach(c=>{
        c.addEventListener('change',updateBatchUI);
      });

      $('#btn-select-preparing')?.addEventListener('click',()=>{
        getRowChecks().forEach(c=>{
          c.checked=(c.dataset.status==='preparing');
        });
        updateBatchUI();
      });

      $('#btn-clear-selection')?.addEventListener('click',()=>{
        getRowChecks().forEach(c=>{c.checked=false;});
        updateBatchUI();
      });

      $('#btn-batch-print')?.addEventListener('click',()=>{
        const ids=Array.from(getRowChecks()).filter(c=>c.checked).map(c=>c.dataset.id);
        if(!ids.length){toast('กรุณาเลือกรายการที่ต้องการพิมพ์อย่างน้อย 1 รายการ',true);return;}
        openShippingLabels({ids});
      });

      $('#btn-print-all-preparing')?.addEventListener('click',()=>{
        openShippingLabels({preparing:1});
      });
    }
  }
  async function openCallCenterModal(taskId,overrideDonationId='',draftOverride=null){
    if(!roleAllows('tasks',true)){toast('ไม่มีสิทธิ์แก้ไขงานติดตาม',true);return;}
    try{
      const ctx=await api('callcenter-context',{task_id:taskId,...(overrideDonationId?{donation_id:overrideDonationId}:{})});
      const task=ctx.task||{};
      const contact=ctx.contact||null;
      const donation=ctx.donation||null;
      const contactDonations=ctx.contact_donations||[];
      const existingShip=ctx.existing_shipment||null;
      const hadeeyaItems=ctx.hadeeya_items||[];

      const cName=draftOverride?.name ?? (contact?.name||'');
      const cPhone=draftOverride?.phone ?? (contact?.phone||'');
      const cAddress=draftOverride?.address ?? (contact?.address||'');
      const cProvince=draftOverride?.province ?? (contact?.province || detectThaiProvince(cAddress) || '');
      const userNotesOnly=String(task.note||'').startsWith('ยอดบริจาค:')?'':(task.note||'');
      const taskNote=draftOverride?.note ?? userNotesOnly;

      const isReturnedCase=existingShip?.status==='returned' || String(task.title||'').includes('พัสดุตีกลับ');
      let selectedHStatus='';
      if(!donation){
        selectedHStatus='none';
      } else if(isReturnedCase || ['receive','confirmed','confirmed_call'].includes(donation.hadeeya_status) || donation.hadeeya_id || existingShip?.hadeeya_id){
        selectedHStatus='receive';
      } else if(['none','no_hadeeya','self_pickup'].includes(donation.hadeeya_status)){
        selectedHStatus='none';
      } else {
        selectedHStatus='receive';
      }
      const initCcHadItems=(Array.isArray(donation?.hadeeya_items)&&donation.hadeeya_items.length)
        ?donation.hadeeya_items.map(x=>({hadeeya_id:String(x.hadeeya_id),qty:Math.max(1,Number(x.qty||1))}))
        :(donation?.hadeeya_id
          ?[{hadeeya_id:String(donation.hadeeya_id),qty:Math.max(1,Number(donation.hadeeya_qty||1))}]
          :(existingShip?.hadeeya_id
            ?[{hadeeya_id:String(existingShip.hadeeya_id),qty:Math.max(1,Number(existingShip.quantity||1))}]
            :[]));

      const addDaysIso=n=>{const d=new Date();d.setDate(d.getDate()+n);return fmtIsoDate(d);};
      const todayIso=fmtIsoDate(new Date());
      const defaultCallbackDate=(task.status==='callback' && task.due_date && task.due_date>=todayIso)?task.due_date:addDaysIso(1);

      const donSummaryHtml=donation
        ? `<strong>${money(donation.amount_satang||0)}</strong>${ctx.campaign_name?`<span>· ${esc(ctx.campaign_name)}</span>`:''}${contactDonations.length>1?`<select id="cc-donation-select" title="สลับยอดบริจาค">${contactDonations.map(d=>`<option value="${esc(d.id)}" ${d.id===donation.id?'selected':''}>${money(d.amount_satang)} (${esc(dateDisplay(d.donated_at))})</option>`).join('')}</select>`:''}`
        : `<span>${esc(task.title||'อัปเดตข้อมูลสมาชิก')}</span>`;

      const returnAlertHtml=isReturnedCase
        ? `<div class="cc-return-alert"><strong>📦 พัสดุตีกลับ (ต้องโทรขอที่อยู่จัดส่งใหม่)</strong>${existingShip?.tracking_no?` · เลขพัสดุเดิม <strong>${esc(existingShip.tracking_no)}</strong>`:''}<br>กรุณาตรวจสอบและแก้ไขที่อยู่จัดส่งด้านล่าง เมื่อกดบันทึก ระบบจะปรับใบจัดส่งเดิมกลับเป็น <em>เตรียมจัดส่ง</em> เพื่อส่งใหม่อัตโนมัติ</div>`
        : '';

      const isWrongNumCase=(task.status==='unreachable');
      const avatarChar=esc((cName||'ผ').trim().slice(0,1));

      const html=`
        <div class="cc-hero-card">
          <div class="cc-hero-left">
            <div class="cc-hero-avatar">${avatarChar}</div>
            <div class="cc-hero-info">
              <div class="cc-hero-name-row">
                <h4 id="cc-hero-name">${esc(cName||'ผู้บริจาค')}</h4>
                ${isWrongNumCase?`<span class="pill red">⚠️ เบอร์ผิด</span>`:''}
              </div>
              <div class="cc-hero-meta">${donSummaryHtml}</div>
            </div>
          </div>
          <div class="cc-hero-actions">
            ${cPhone?`<a class="cc-call-hero" id="cc-hero-tel" href="tel:${esc(cPhone)}">📞 ${esc(cPhone)}</a>`:`<span class="cc-tag warn">ไม่มีเบอร์โทร</span>`}
            ${contact?`<button type="button" class="btn small cc-edit-toggle" id="btn-cc-edit-recipient" title="แก้ไขชื่อ เบอร์โทร หรือจังหวัดผู้รับ">✎ แก้ชื่อ/เบอร์</button>`:''}
          </div>
        </div>
        ${returnAlertHtml}

        ${contact?`<div id="cc-recipient-extra" class="cc-recipient-drawer ${isWrongNumCase?'':'hidden'}">
          <div class="cc-recipient-drawer-head">
            <span>✎ แก้ไขข้อมูลผู้รับ</span>
            <small class="muted">อัปเดตลงทะเบียนสมาชิกอัตโนมัติเมื่อบันทึก</small>
          </div>
          <div class="cc-inline-fields">
            <label class="form-field">
              <span class="field-title">ชื่อ-นามสกุลผู้รับ</span>
              <input type="text" id="cc-con-name" value="${esc(cName)}" placeholder="ชื่อ-นามสกุล">
            </label>
            <label class="form-field">
              <span class="field-title">เบอร์โทรศัพท์</span>
              <input type="tel" id="cc-con-phone" value="${esc(cPhone)}" placeholder="08X-XXX-XXXX">
            </label>
            <label class="form-field">
              <span class="field-title">จังหวัด</span>
              <input type="text" id="cc-con-province" value="${esc(cProvince)}" placeholder="เช่น ปัตตานี">
            </label>
          </div>
        </div>`:''}

        <div class="cc-quick-miss-bar">
          <span class="cc-quick-miss-label">ยังไม่ได้คุยสาย?</span>
          <div class="cc-quick-miss-btns">
            <button type="button" class="btn small cc-btn-retry" id="btn-cc-no-answer">📵 ไม่รับสาย</button>
            <button type="button" class="btn small cc-btn-callback" id="btn-cc-toggle-callback">📅 นัดโทรกลับ</button>
            <button type="button" class="btn small cc-btn-wrong" id="btn-cc-wrong-num">⚠️ เบอร์ผิด</button>
          </div>
        </div>

        <div id="cc-callback-drawer" class="cc-callback-drawer hidden">
          <div class="cc-callback-left">
            <span>📅 วันนัดโทรกลับ:</span>
            <input type="date" id="cc-callback-date" value="${esc(defaultCallbackDate)}" min="${esc(todayIso)}">
            <button type="button" class="btn small" data-cb-offset="1">พรุ่งนี้</button>
            <button type="button" class="btn small" data-cb-offset="3">+3 วัน</button>
          </div>
          <button type="button" class="btn small primary" id="btn-cc-confirm-callback">✓ บันทึกวันนัด</button>
        </div>

        <form id="cc-resolve-form" novalidate>
          <div class="cc-step-box">
            ${donation?`<div class="cc-section-card">
              <div class="cc-step-label">
                <span class="cc-step-title"><i class="cc-step-num">1</i> ผู้บริจาคต้องการรับของฮาดียะห์หรือไม่?</span>
              </div>
              <div class="cc-choice-grid" role="radiogroup" aria-label="การรับฮาดียะห์">
                <button type="button" class="cc-choice-btn" data-hchoice="receive">
                  <span class="cc-choice-check">✓</span>
                  <strong>🎁 รับฮาดียะห์</strong>
                  <small>จัดส่งทางพัสดุ</small>
                </button>
                <button type="button" class="cc-choice-btn" data-hchoice="none">
                  <span class="cc-choice-check">✓</span>
                  <strong>✕ ไม่รับฮาดียะห์</strong>
                  <small>บริจาคอย่างเดียว</small>
                </button>
              </div>
              <div id="cc-hadeeya-box" class="cc-hadeeya-inner hidden">
                <div class="mh-widget" id="cc-mh-widget" data-init="${esc(JSON.stringify(initCcHadItems))}">
                  <div class="field-title" style="display:flex;align-items:center;justify-content:space-between">
                    <span>ของฮาดียะห์ที่รับ <span class="req-star">*</span> <span class="opt-tag">(เลือกเพิ่มได้หลายรายการ)</span></span>
                    <span class="pill green mh-count-badge hidden"></span>
                  </div>
                  <div class="relation-picker mh-picker">
                    <span class="relation-icon" aria-hidden="true">⌕</span>
                    <input type="text" class="relation-search mh-search-input" autocomplete="off" placeholder="คลิกเพื่อค้นหาและเพิ่มของฮาดียะห์ (เลือกเพิ่มได้หลายรายการ)…">
                    <div class="relation-results mh-results hidden"></div>
                  </div>
                  <div class="mh-selected-list"></div>
                  <input type="hidden" class="mh-json-input" id="cc-hadeeya-items-json" value="${esc(JSON.stringify(initCcHadItems))}">
                </div>
              </div>
            </div>`:''}

            <div id="cc-address-box" class="cc-section-card ${contact?'':'hidden'}">
              <div class="cc-addr-head">
                <span class="cc-step-title"><i class="cc-step-num">${donation?'2':'1'}</i> ${isReturnedCase?'ที่อยู่จัดส่งใหม่ (แก้ไขที่อยู่เดิมที่ตีกลับ)':'ที่อยู่จัดส่งพัสดุ'} <span class="req-star" id="cc-addr-req">*</span></span>
                <span id="cc-prov-badge" class="cc-tag ${cProvince?'ok':'muted'}">${cProvince?`📍 จ.${esc(cProvince)}`:'พิมพ์จังหวัดในที่อยู่ได้เลย'}</span>
              </div>
              <textarea id="cc-con-address" class="cc-addr-input" rows="2" placeholder="วางหรือพิมพ์ที่อยู่จัดส่ง (บ้านเลขที่ หมู่ ถนน ตำบล อำเภอ จังหวัด รหัสไปรษณีย์)…">${esc(cAddress)}</textarea>
            </div>

            <div class="cc-note-wrap">
              <input type="text" id="cc-task-note" value="${esc(taskNote)}" placeholder="💬 หมายเหตุการโทรเพิ่มเติม เช่น ส่งช่วงเช้า / ฝากป้อมยาม (เว้นว่างได้)…">
            </div>
          </div>

          <div class="cc-submit-area">
            <button type="submit" class="btn primary cc-btn-complete" id="btn-cc-complete">✓ ${isReturnedCase?'บันทึกที่อยู่ใหม่และส่งพัสดุซ้ำ':'บันทึกข้อมูลและปิดงาน'}</button>
            <div class="cc-auto-summary" id="cc-auto-summary"></div>
          </div>
        </form>
      `;

      modal('📞 บันทึกผลการโทรผู้บริจาค',html,false);

      const modalRootEl=$('#modal-body');
      const formEl=$('#cc-resolve-form');
      const nameEl=$('#cc-con-name',modalRootEl);
      const phoneEl=$('#cc-con-phone',modalRootEl);
      const addrEl=$('#cc-con-address',formEl);
      const provEl=$('#cc-con-province',modalRootEl);
      const provBadgeEl=$('#cc-prov-badge',formEl);
      const recipientExtraEl=$('#cc-recipient-extra',modalRootEl);
      const addressBoxEl=$('#cc-address-box',formEl);
      const hadeeyaBoxEl=$('#cc-hadeeya-box',formEl);
      const hadeeyaItemsJsonEl=$('#cc-hadeeya-items-json',formEl);
      const noteEl=$('#cc-task-note',formEl);
      const ccStockMeta={};
      for(const hi of hadeeyaItems){
        ccStockMeta[hi.id]=`${hi.sku?`[${hi.sku}] `:''}${hi.name} (เหลือ ${num(hi.stock_qty)} ${hi.unit||'ชิ้น'})`;
        state.options.hadeeya=state.options.hadeeya||{};
        state.options.hadeeya[hi.id]=hi.name;
      }
      wireMultiHadeeyaWidgets(formEl,{customLabels:ccStockMeta});
      const autoSummaryEl=$('#cc-auto-summary',formEl);
      const cbDrawer=$('#cc-callback-drawer');
      const cbDateEl=$('#cc-callback-date');

      const updateProvBadge=()=>{
        const p=provEl?.value.trim()||'';
        if(provBadgeEl){
          provBadgeEl.textContent=p?`📍 จ.${p}`:'พิมพ์จังหวัดในที่อยู่ได้เลย';
          provBadgeEl.className=`cc-tag ${p?'ok':'muted'}`;
        }
      };

      const syncChoiceUI=()=>{
        formEl.querySelectorAll('[data-hchoice]').forEach(b=>{
          b.classList.toggle('is-selected',b.dataset.hchoice===selectedHStatus);
        });
        const needsShip=selectedHStatus==='receive';
        hadeeyaBoxEl?.classList.toggle('hidden',!donation || !needsShip);
        if(contact){
          addressBoxEl?.classList.toggle('hidden',Boolean(donation) && !needsShip);
        }
        if(autoSummaryEl){
          if(!donation){
            autoSummaryEl.textContent='ระบบจะบันทึกที่อยู่ลงโปรไฟล์สมาชิก และปิดงานนี้ทันที';
          } else if(selectedHStatus==='receive'){
            autoSummaryEl.textContent=existingShip
              ? 'ระบบจะอัปเดตที่อยู่ + ฮาดียะห์ลงใบจัดส่งเดิมให้อัตโนมัติ (ไม่สร้างซ้ำ) และปิดงานทันที'
              : 'ระบบจะบันทึกที่อยู่ + ฮาดียะห์ + สร้างใบเตรียมจัดส่งตัดสต็อกอัตโนมัติ และปิดงานทันที';
          } else {
            autoSummaryEl.textContent='ระบบจะบันทึกว่า "ไม่รับฮาดียะห์" และปิดงานทันที';
          }
        }
      };
      syncChoiceUI();

      formEl.querySelectorAll('[data-hchoice]').forEach(b=>b.addEventListener('click',()=>{
        selectedHStatus=b.dataset.hchoice;
        syncChoiceUI();
        if(selectedHStatus==='receive' && !addrEl?.value.trim())addrEl?.focus();
      }));

      $('#btn-cc-edit-recipient',modalRootEl)?.addEventListener('click',()=>{
        recipientExtraEl?.classList.toggle('hidden');
        if(!recipientExtraEl?.classList.contains('hidden'))phoneEl?.focus();
      });

      nameEl?.addEventListener('input',()=>{
        const heroName=$('#cc-hero-name');
        if(heroName && nameEl.value.trim())heroName.textContent=nameEl.value.trim();
      });

      phoneEl?.addEventListener('input',()=>{
        applyPhoneMask(phoneEl);
        const heroTel=$('#cc-hero-tel');
        if(heroTel && phoneEl.value.trim()){
          heroTel.href='tel:'+phoneEl.value.trim();
          heroTel.textContent='📞 '+phoneEl.value.trim();
        }
      });
      phoneEl?.addEventListener('blur',()=>{phoneEl.value=formatThaiPhone(phoneEl.value);});

      addrEl?.addEventListener('input',()=>{
        const detected=detectThaiProvince(addrEl.value);
        if(detected && provEl){
          provEl.value=detected;
          updateProvBadge();
        }
      });
      provEl?.addEventListener('input',updateProvBadge);

      $('#cc-donation-select')?.addEventListener('change',e=>{
        openCallCenterModal(taskId,e.target.value,{
          name:nameEl?.value||'',
          phone:phoneEl?.value||'',
          address:addrEl?.value||'',
          province:provEl?.value||'',
          note:noteEl?.value||'',
        });
      });

      $('#btn-cc-toggle-callback')?.addEventListener('click',()=>{
        cbDrawer?.classList.toggle('hidden');
        if(!cbDrawer?.classList.contains('hidden'))cbDateEl?.focus();
      });

      cbDrawer?.querySelectorAll('[data-cb-offset]').forEach(chip=>chip.addEventListener('click',()=>{
        if(cbDateEl)cbDateEl.value=addDaysIso(Number(chip.dataset.cbOffset||1));
      }));

      const submitOutcome=async outcome=>{
        let ccPickedItems=[];
        try{ccPickedItems=JSON.parse(hadeeyaItemsJsonEl?.value||'[]')||[];}catch(_){ccPickedItems=[];}
        if(outcome==='complete' && selectedHStatus==='receive'){
          if(!ccPickedItems.length){
            toast('กรุณาเลือกของฮาดียะห์อย่างน้อย 1 รายการ',true);
            formEl.querySelector('.mh-search-input')?.focus();
            return;
          }
          if(!addrEl?.value.trim()){
            toast('กรุณากรอกที่อยู่จัดส่งพัสดุ',true);
            addrEl?.focus();
            return;
          }
        }
        if(outcome==='callback' && !cbDateEl?.value){
          toast('กรุณาเลือกวันนัดโทรกลับ',true);
          cbDateEl?.focus();
          return;
        }

        const modalRoot=$('#modal-body');
        const allBtns=modalRoot?modalRoot.querySelectorAll('button'):[];
        allBtns.forEach(b=>{b.disabled=true;});
        try{
          const wantsGift=selectedHStatus==='receive'||selectedHStatus==='self_pickup';
          const payload={
            task_id:taskId,
            outcome,
            contact_id:contact?.id||'',
            donation_id:donation?.id||'',
            contact_name:nameEl?.value.trim()||'',
            contact_phone:phoneEl?.value.trim()||'',
            contact_address:addrEl?.value.trim()||'',
            contact_province:provEl?.value.trim()||'',
            hadeeya_status:selectedHStatus||'none',
            hadeeya_items:wantsGift?ccPickedItems:[],
            hadeeya_id:(wantsGift&&ccPickedItems[0])?ccPickedItems[0].hadeeya_id:'',
            hadeeya_qty:wantsGift?ccPickedItems.reduce((s,x)=>s+Math.max(1,Number(x.qty||1)),0):0,
            due_date:cbDateEl?.value||'',
            task_note:noteEl?.value.trim()||'',
          };
          const res=await api('callcenter-resolve',{},'POST',payload);
          delete state.options.contacts;
          delete state.optionItems.contacts;
          delete state.options.donations;
          delete state.optionItems.donations;
          delete state.options.stock_lots;
          delete state.optionItems.stock_lots;
          delete state.options.shipments;
          delete state.optionItems.shipments;
          closeModal();
          toast(res.message||'บันทึกผลการโทรเรียบร้อย');
          render();
        }catch(err){
          toast(err.message,true);
          allBtns.forEach(b=>{b.disabled=false;});
        }
      };

      $('#btn-cc-no-answer')?.addEventListener('click',()=>submitOutcome('no_answer'));
      $('#btn-cc-wrong-num')?.addEventListener('click',()=>submitOutcome('unreachable'));
      $('#btn-cc-confirm-callback')?.addEventListener('click',()=>submitOutcome('callback'));
      formEl.addEventListener('submit',e=>{
        e.preventDefault();
        submitOutcome('complete');
      });

      if(selectedHStatus==='receive' && !cAddress.trim()){
        setTimeout(()=>addrEl?.focus(),60);
      }
    }catch(err){
      toast(err.message,true);
    }
  }

  function flattenGroupedImportClient(groups){
    const out=[];
    for(const grp of groups){
      if(!grp||typeof grp!=='object'||Array.isArray(grp))continue;
      const families=Array.isArray(grp.families)?grp.families:[];
      const addresses=Array.isArray(grp.addresses)?grp.addresses:[];
      const legacies=Array.isArray(grp.legacy_records)?grp.legacy_records:[];
      let bestAddr=null;
      for(const a of addresses){
        if(!a||typeof a!=='object'||String(a.is_deleted||'0')==='1')continue;
        if(String(a.main_address||'0')==='1'){bestAddr=a;break;}
        if(!bestAddr)bestAddr=a;
      }
      if(families.length){
        for(const fam of families){
          if(!fam||typeof fam!=='object')continue;
          const m={...fam};
          if(fam.id)m.legacy_id='WC-'+String(fam.id).trim();
          if(bestAddr){
            for(const k of ['address','tambon','ampor','province','zipcode']){
              if(!String(m[k]||'').trim() && String(bestAddr[k]||'').trim())m[k]=bestAddr[k];
            }
            if(!String(m.tel||'').trim() && String(bestAddr.tel||'').trim())m.tel=bestAddr.tel;
            if(!String(m.name||'').trim() && String(bestAddr.name||'').trim())m.name=bestAddr.name;
          }
          if(legacies[0] && typeof legacies[0]==='object'){
            for(const k of ['address','tambon','ampor','province','zipcode','tel','name','email','job']){
              if(!String(m[k]||'').trim() && String(legacies[0][k]||'').trim())m[k]=legacies[0][k];
            }
          }
          out.push(m);
        }
        continue;
      }
      if(bestAddr){
        const m={...bestAddr};
        if(bestAddr.family_id)m.legacy_id='WC-'+String(bestAddr.family_id).trim();
        else if(grp.match_key)m.legacy_id='WC-GRP-'+String(grp.match_key).trim();
        out.push(m);
        continue;
      }
      if(legacies[0] && typeof legacies[0]==='object'){
        const m={...legacies[0]};
        if(legacies[0].id)m.legacy_id='WC-LEG-'+String(legacies[0].id).trim();
        out.push(m);
      }
    }
    return out;
  }

  function extractCleanPhoneClient(rawTel){
    const s=String(rawTel||'').replace(/\u00A0/g,' ').trim().replace(/^[.,;:'"`~]+/,'');
    if(!s)return '';
    const m11=s.match(/(?<!\d)00([689]\d{8})(?!\d)/);
    if(m11)return formatThaiPhone('0'+m11[1]);
    const matches=s.match(/0\d[\d\- ]{7,13}/g)||[];
    for(const cand of matches){
      const d=cand.replace(/\D+/g,'');
      if((d.length===9||d.length===10)&&/^0[2-9]/.test(d)&&!/^(\d)\1+$/.test(d)&&d!=='0123456789'){
        return formatThaiPhone(d);
      }
    }
    const allD=s.replace(/\D+/g,'');
    if(allD.length===11&&/^00[689]/.test(allD))return formatThaiPhone(allD.slice(1));
    if((allD.length===9||allD.length===10)&&/^0[2-9]/.test(allD)&&!/^(\d)\1+$/.test(allD)){
      return formatThaiPhone(allD);
    }
    return '';
  }

  function parseImportRawClient(rawText){
    const text=String(rawText||'').replace(/^\uFEFF/,'').trim();
    if(!text)return [];
    try{
      const parsed=JSON.parse(text);
      if(Array.isArray(parsed))return parsed.filter(x=>x&&typeof x==='object'&&!Array.isArray(x));
      if(parsed && typeof parsed==='object'){
        if(Array.isArray(parsed.groups))return flattenGroupedImportClient(parsed.groups);
        for(const k of ['items','records','data','contacts','families']){
          if(Array.isArray(parsed[k]))return parsed[k].filter(x=>x&&typeof x==='object'&&!Array.isArray(x));
        }
        return [parsed];
      }
    }catch(_){}

    if(text.startsWith('{')||text.startsWith('[')){
      const items=[];
      let depth=0,inStr=false,escFlag=false,objStart=-1;
      for(let i=0;i<text.length;i++){
        const ch=text[i];
        if(inStr){
          if(escFlag)escFlag=false;
          else if(ch==='\\')escFlag=true;
          else if(ch==='"')inStr=false;
          continue;
        }
        if(ch==='"')inStr=true;
        else if(ch==='{'){
          if(depth===0)objStart=i;
          depth++;
        } else if(ch==='}'){
          if(depth>0){
            depth--;
            if(depth===0 && objStart>=0){
              try{
                const obj=JSON.parse(text.slice(objStart,i+1));
                if(obj && typeof obj==='object' && !Array.isArray(obj))items.push(obj);
              }catch(_){}
              objStart=-1;
            }
          }
        }
      }
      if(items.length)return items;
      throw new Error('รูปแบบ JSON ไม่ถูกต้อง กรุณาตรวจสอบวงเล็บปีกกา { ... }');
    }

    // CSV / TSV fallback
    const lines=text.split(/\r?\n/).filter(l=>l.trim()!=='');
    if(lines.length<2)return [];
    const delim=(lines[0].split('\t').length>lines[0].split(',').length)?'\t':',';
    const splitRow=line=>{
      const cols=[];let cur='',inQ=false;
      for(let i=0;i<line.length;i++){
        const c=line[i];
        if(c==='"'){
          if(inQ && line[i+1]==='"'){cur+='"';i++;}
          else inQ=!inQ;
        } else if(c===delim && !inQ){cols.push(cur.trim());cur='';}
        else cur+=c;
      }
      cols.push(cur.trim());
      return cols;
    };
    const headers=splitRow(lines[0]);
    const out=[];
    for(let r=1;r<lines.length;r++){
      const vals=splitRow(lines[r]);
      if(!vals.some(v=>v!==''))continue;
      const obj={};
      headers.forEach((h,idx)=>{if(h)obj[h]=vals[idx]??'';});
      out.push(obj);
    }
    return out;
  }

  function previewImportItemClient(raw){
    const clean=(v,noNum=false)=>{
      if(v===null||v===undefined||typeof v==='object')return '';
      const s=String(v).replace(/\u00A0/g,' ').trim().replace(/\s+/g,' ');
      if(!s||s==='-'||s==='--'||s==='null'||s==='undefined')return '';
      if(/^(--|เลือก|ไม่ระบุ|select)/i.test(s))return '';
      if(noNum && /^\d+$/.test(s))return '';
      return s;
    };
    const personal=(raw.personal&&typeof raw.personal==='object')?raw.personal:{};
    const addrObj=(raw.address&&typeof raw.address==='object')?raw.address:null;
    const metaObj=(raw.meta&&typeof raw.meta==='object')?raw.meta:{};

    let legacyId=clean(raw.legacy_id||raw['รหัสระบบเก่า']);
    if(!legacyId){
      const sid=clean(raw.source_id);
      if(sid)legacyId='WC-'+sid;
      else{
        const m=String(metaObj.url||'').match(/\/family\/edit\/(\d+)/);
        if(m)legacyId='WC-'+m[1];
      }
    }
    const name=clean(personal.name??raw.name??raw.fullname??raw.full_name??raw['ชื่อ-นามสกุล']??raw['ชื่อ']);
    const rawTel=clean(personal.tel??personal.phone??raw.phone??raw.tel??raw.mobile??raw['เบอร์โทรศัพท์']??raw['เบอร์โทร']);
    let phone=extractCleanPhoneClient(rawTel);

    let province='',fullAddr='';
    if(addrObj){
      const line=clean(addrObj.address);
      const sub=clean(addrObj.subdistrictText||addrObj.subdistrict||addrObj.tambon,true);
      const dist=clean(addrObj.districtText||addrObj.district||addrObj.ampor,true);
      let prov=clean(addrObj.provinceText||addrObj.province,true);
      const zip=clean(addrObj.zipcodeText||addrObj.zipcode);
      if(prov){const dp=detectThaiProvince(prov);if(dp)prov=dp;}
      else if(line)prov=detectThaiProvince(line);
      province=prov;
      const isBkk=(prov==='กรุงเทพมหานคร');
      const parts=[];
      if(line)parts.push(line);
      if(sub && !line.includes(sub))parts.push(/^(แขวง|ต\.|ตำบล)/.test(sub)?sub:((isBkk?'แขวง':'ต.')+sub));
      if(dist && !line.includes(dist))parts.push(/^(เขต|อ\.|อำเภอ)/.test(dist)?dist:((isBkk?'เขต':'อ.')+dist));
      if(prov && !line.includes(prov))parts.push((isBkk||/^(จ\.|จังหวัด)/.test(prov))?prov:('จ.'+prov));
      if(zip && !line.includes(zip))parts.push(zip);
      fullAddr=parts.join(' ');
    } else {
      const line=clean(raw.address??raw['ที่อยู่']??raw['ที่อยู่จัดส่ง']);
      const sub=clean(raw.tambon??raw.subdistrictText??raw.subdistrict??raw['ตำบล']??raw['แขวง'],true);
      const dist=clean(raw.ampor??raw.amphoe??raw.districtText??raw.district??raw['อำเภอ']??raw['เขต'],true);
      let prov=clean(raw.province??raw['จังหวัด'],true);
      const zip=clean(raw.zipcode??raw['รหัสไปรษณีย์']);
      if(prov){const dp=detectThaiProvince(prov);if(dp)prov=dp;}
      else if(line)prov=detectThaiProvince(line);
      province=prov;
      const isBkk=(prov==='กรุงเทพมหานคร');
      const parts=[];
      if(line)parts.push(line);
      if(sub && !line.includes(sub))parts.push(/^(แขวง|ต\.|ตำบล)/.test(sub)?sub:((isBkk?'แขวง':'ต.')+sub));
      if(dist && !line.includes(dist))parts.push(/^(เขต|อ\.|อำเภอ)/.test(dist)?dist:((isBkk?'เขต':'อ.')+dist));
      if(prov && !line.includes(prov))parts.push((isBkk||/^(จ\.|จังหวัด)/.test(prov))?prov:('จ.'+prov));
      if(zip && zip!=='00000' && !line.includes(zip))parts.push(zip);
      fullAddr=parts.join(' ');
    }
    if(!phone && fullAddr)phone=extractCleanPhoneClient(fullAddr);
    if(!name && !phone && !fullAddr)return null;

    return {
      legacy_id:legacyId,
      name:name||(phone?`ไม่ระบุชื่อ (${phone})`:(legacyId?`ไม่ระบุชื่อ (${legacyId})`:'ไม่ระบุชื่อ')),
      phone,
      province,
      address:fullAddr,
    };
  }

  async function extractZipItemsClient(arrayBuf){
    const bytes=new Uint8Array(arrayBuf);
    const view=new DataView(arrayBuf);
    const len=bytes.length;
    if(len<22)throw new Error('ไฟล์ .zip ไม่สมบูรณ์');
    const minOff=Math.max(0,len-65557);
    let eocd=-1;
    for(let i=len-22;i>=minOff;i--){
      if(bytes[i]===0x50 && view.getUint32(i,true)===0x06054b50){eocd=i;break;}
    }
    if(eocd<0)throw new Error('ไม่พบสารบัญไฟล์ .zip');
    const cdSize=view.getUint32(eocd+12,true);
    const cdOffset=view.getUint32(eocd+16,true);
    const cdEnd=Math.min(len,cdOffset+cdSize);
    const dec=new TextDecoder('utf-8');
    let pos=cdOffset;
    const allItems=[];
    let subFileCount=0;

    while(pos+46<=cdEnd && view.getUint32(pos,true)===0x02014b50){
      const method=view.getUint16(pos+10,true);
      const compSize=view.getUint32(pos+20,true);
      const uncompSize=view.getUint32(pos+24,true);
      const nameLen=view.getUint16(pos+28,true);
      const extraLen=view.getUint16(pos+30,true);
      const commentLen=view.getUint16(pos+32,true);
      const localOff=view.getUint32(pos+42,true);
      const entryName=dec.decode(bytes.subarray(pos+46,pos+46+nameLen)).replace(/\\/g,'/');
      pos+=46+nameLen+extraLen+commentLen;

      const baseName=entryName.split('/').pop()||'';
      if(entryName.endsWith('/')||entryName.startsWith('__MACOSX/')||baseName.startsWith('.'))continue;
      if(!/\.(json|jsonl|ndjson|txt|csv|tsv)$/i.test(baseName))continue;
      if(compSize===0||uncompSize===0||localOff+30>len)continue;
      if(view.getUint32(localOff,true)!==0x04034b50)continue;

      const lNameLen=view.getUint16(localOff+26,true);
      const lExtraLen=view.getUint16(localOff+28,true);
      const dataOff=localOff+30+lNameLen+lExtraLen;
      if(dataOff+compSize>len)continue;
      const compSlice=bytes.subarray(dataOff,dataOff+compSize);

      let textContent='';
      if(method===0){
        textContent=dec.decode(compSlice);
      } else if(method===8 && typeof DecompressionStream==='function'){
        const ds=new DecompressionStream('deflate-raw');
        const writer=ds.writable.getWriter();
        writer.write(compSlice).catch(()=>{});
        writer.close().catch(()=>{});
        textContent=await new Response(ds.readable).text();
      } else {
        throw new Error(`ไฟล์ ${baseName} ใน .zip ใช้วิธีบีบอัดที่ไม่รองรับ`);
      }

      if(textContent){
        subFileCount++;
        try{
          const sub=parseImportRawClient(textContent);
          for(const it of sub)allItems.push(it);
        }catch(_){}
      }
    }
    return {items:allItems,subFileCount};
  }

  async function openCampaignHadeeyaModal(campaignId){
    if(!roleAllows('campaigns',true)){toast('ไม่มีสิทธิ์แก้ไขโครงการ',true);return;}
    try{
      const [info,hadOpts]=await Promise.all([
        api('campaign-hadeeya',{campaign_id:campaignId}),
        optionNames('hadeeya')
      ]);
      const selectedSet=new Set(info.linked_hadeeya_ids||[]);
      const allEntries=Object.entries(hadOpts||{});
      const html=`
        <form id="camp-hadeeya-form" class="stack">
          <div class="imp-watch-banner">
            <div>
              <strong>🎁 ผูกรายการฮาดียะห์กับโครงการ: ${esc(info.campaign_name||campaignId)}</strong>
              <div class="muted">เลือกแล้ว <strong id="camp-had-sel-count">${num(selectedSet.size)}</strong> รายการ · รายการที่เลือกจะแสดงในรายงานสต็อกของแคมเปญนี้</div>
            </div>
          </div>
          <input type="search" id="camp-had-search" class="search-input" placeholder="พิมพ์ค้นหาชื่อหรือรหัสฮาดียะห์…">
          <div class="camp-had-list" id="camp-had-list"></div>
          <div class="form-actions">
            <button type="button" class="btn" id="cancel-modal">ยกเลิก</button>
            <button type="submit" class="btn primary" id="camp-had-save">บันทึกการผูกฮาดียะห์</button>
          </div>
        </form>`;
      modal('จัดการฮาดียะห์ที่ผูกกับโครงการ',html);
      $('#cancel-modal').onclick=closeModal;
      const listEl=$('#camp-had-list');
      const countEl=$('#camp-had-sel-count');
      const renderList=(kw='')=>{
        const q=kw.trim().toLowerCase();
        const sorted=allEntries.filter(([,nm])=>!q||String(nm).toLowerCase().includes(q));
        sorted.sort((a,b)=>(selectedSet.has(b[0])?1:0)-(selectedSet.has(a[0])?1:0));
        const slice=sorted.slice(0,250);
        listEl.innerHTML=slice.length?slice.map(([hid,nm])=>`<label class="camp-had-item"><input type="checkbox" value="${esc(hid)}" ${selectedSet.has(hid)?'checked':''}><span>${esc(nm)}</span></label>`).join(''):'<div class="muted">ไม่พบรายการฮาดียะห์ที่ค้นหา</div>';
        listEl.querySelectorAll('input[type=checkbox]').forEach(cb=>cb.addEventListener('change',()=>{
          if(cb.checked)selectedSet.add(cb.value);else selectedSet.delete(cb.value);
          countEl.textContent=num(selectedSet.size);
        }));
      };
      renderList();
      $('#camp-had-search')?.addEventListener('input',e=>renderList(e.target.value));
      $('#camp-hadeeya-form').onsubmit=async e=>{
        e.preventDefault();
        const btnEl=$('#camp-had-save');btnEl.disabled=true;
        try{
          const res=await api('campaign-hadeeya',{},'POST',{campaign_id:campaignId,hadeeya_ids:Array.from(selectedSet)});
          closeModal();
          toast(`บันทึกฮาดียะห์ที่ผูกไว้ ${num(res.linked_hadeeya_count)} รายการเรียบร้อย`);
          render();
        }catch(err){
          toast(err.message,true);
          btnEl.disabled=false;
        }
      };
    }catch(err){toast(err.message,true);}
  }

  function openImportHadeeyaModal(){
    if(!roleAllows('hadeeya',true)){toast('ไม่มีสิทธิ์นำเข้าข้อมูลฮาดียะห์',true);return;}
    const html=`
      <form id="hadeeya-import-form" class="stack">
        <div class="imp-watch-banner">
          <div>
            <strong>🎁 นำเข้าข้อมูลจากระบบ Hadeeya V2 (<code>?page=export</code>)</strong>
            <div class="muted">รองรับไฟล์ JSON จากหน้า Export ของ Hadeeya V2 เช่น <code>hadeeya-v2-grouped-*.json</code>, <code>hadeeya</code>, <code>hadeeya_stock</code> และ <code>campaign</code> (เลือกพร้อมกันหลายไฟล์ได้)</div>
          </div>
        </div>
        <div class="form-grid">
          <label class="form-field field-full">
            <span class="field-title">เลือกไฟล์ JSON จาก Hadeeya V2 <span class="req-star">*</span></span>
            <input type="file" id="hdy-imp-files" accept=".json,application/json" multiple required>
          </label>
          <label class="form-field">
            <span class="field-title">รายการที่ถูกลบในระบบเดิม (status=3)</span>
            <select id="hdy-imp-skip-deleted">
              <option value="1" selected>ข้ามรายการที่ลบแล้ว (แนะนำ)</option>
              <option value="0">นำเข้าทั้งหมด (ตั้งเป็นปิดใช้งาน)</option>
            </select>
          </label>
          <label class="form-field">
            <span class="field-title">การอัปเดตยอดสต็อกคงเหลือ (stock_lots)</span>
            <select id="hdy-imp-stock-mode">
              <option value="reset" selected>อัปเดตตามยอดคงเหลือสุทธิปัจจุบัน (รับเข้า - ใช้ไป)</option>
              <option value="keep">สร้างเฉพาะล็อตใหม่ (คงยอดล็อตเดิมใน CRM ไว้)</option>
              <option value="none">ไม่นำเข้าสต็อก (เฉพาะรายการสินค้าฮาดียะห์)</option>
            </select>
          </label>
        </div>
        <p class="secondary-note" id="hdy-imp-status">สำหรับไฟล์ประวัติบริจาคขนาดใหญ่เกิน 64 MB (เช่น <code>donate.json</code>) แนะนำให้รันผ่าน CLI: <code>php scripts/import-hadeeya.php &lt;โฟลเดอร์ไฟล์&gt;</code></p>
        <div class="form-actions">
          <button type="button" class="btn" id="cancel-modal">ยกเลิก</button>
          <button type="submit" class="btn primary" id="hdy-imp-submit">📥 เริ่มนำเข้าข้อมูล</button>
        </div>
      </form>`;
    modal('นำเข้าข้อมูล Hadeeya V2',html);
    $('#cancel-modal').onclick=closeModal;
    $('#hadeeya-import-form').onsubmit=async e=>{
      e.preventDefault();
      const fileInput=$('#hdy-imp-files');
      const files=Array.from(fileInput?.files||[]);
      if(!files.length){toast('กรุณาเลือกไฟล์ JSON อย่างน้อย 1 ไฟล์',true);return;}
      const btnEl=$('#hdy-imp-submit');
      const statusEl=$('#hdy-imp-status');
      btnEl.disabled=true;
      btnEl.textContent='กำลังอ่านและนำเข้าไฟล์…';
      try{
        const stockMode=$('#hdy-imp-stock-mode')?.value||'reset';
        const bundle={
          options:{
            skip_deleted:($('#hdy-imp-skip-deleted')?.value||'1')==='1',
            import_stock:stockMode!=='none',
            reset_stock:stockMode==='reset'
          }
        };
        for(const f of files){
          statusEl.textContent=`กำลังอ่านไฟล์ ${f.name}…`;
          const txt=await f.text();
          const dec=JSON.parse(txt.replace(/^\uFEFF/,''));
          if(dec&&dec.schema==='whitechannel.hadeeya.v2.grouped'&&Array.isArray(dec.items)){
            bundle.grouped=dec.items;
          }else if(Array.isArray(dec)&&dec.length){
            const first=dec[0]||{};
            if(first.hadeeya)bundle.grouped=dec;
            else if('amount_req' in first && 'code' in first)bundle.hadeeya=dec;
            else if('hadeeya_id' in first && 'add_date' in first)bundle.hadeeya_stock=dec;
            else if('is_delivery' in first && 'category_id' in first)bundle.campaign=dec;
            else if('hadeeya_quantity' in first && 'hadeeya_lock' in first)bundle.campaign_hadeeya=dec;
            else if('donate_id' in first && 'hadeeya_id' in first)bundle.donate_hadeeya=dec;
            else if('donate_date' in first && 'track_post' in first)bundle.donate=dec;
          }
        }
        statusEl.textContent='กำลังบันทึกเข้าฐานข้อมูล CRM…';
        const res=await api('import-hadeeya',{},'POST',bundle);
        const st=res.stats||{};
        delete state.options.hadeeya;delete state.optionItems.hadeeya;
        delete state.options.stock_lots;delete state.optionItems.stock_lots;
        delete state.options.campaigns;delete state.optionItems.campaigns;
        closeModal();
        toast(`นำเข้าสำเร็จ: ฮาดียะห์ ${num(st.hadeeya_upserted||0)} รายการ · สต็อก ${num(st.stock_lots_upserted||0)} ล็อต`);
        render();
      }catch(err){
        toast(err.message||'นำเข้าไม่สำเร็จ กรุณาตรวจสอบไฟล์ JSON',true);
        btnEl.disabled=false;
        btnEl.textContent='📥 เริ่มนำเข้าข้อมูล';
      }
    };
  }

  function openImportContactsModal(initialTab='watch'){
    if(!roleAllows('contacts',true)){toast('ไม่มีสิทธิ์นำเข้าข้อมูลสมาชิก',true);return;}
    const html=`
      <div class="imp-mode-tabs" role="tablist">
        <button type="button" class="imp-mode-tab ${initialTab==='watch'?'active':''}" data-imp-tab="watch">🔄 โฟลเดอร์ดูดไฟล์อัตโนมัติ (Auto-Watch)</button>
        <button type="button" class="imp-mode-tab ${initialTab==='manual'?'active':''}" data-imp-tab="manual">📂 อัปโหลดไฟล์ / วางข้อความเอง (หลายไฟล์ & .zip)</button>
      </div>

      <div id="imp-pane-watch" class="${initialTab==='watch'?'':'hidden'}">
        <div class="imp-watch-banner">
          <div>
            <strong>📂 โฟลเดอร์รับไฟล์อัตโนมัติ (โยนไฟล์ .json, .jsonl, .csv หรือ .zip ลงที่นี่ได้เลย)</strong>
            <div class="muted">ระบบจะสแกนดูดข้อมูลเข้าฐานข้อมูลให้อัตโนมัติ และย้ายไฟล์ที่เสร็จแล้วไปเก็บในโฟลเดอร์ <code>done/</code> เพื่อไม่ให้นำเข้าซ้ำ</div>
          </div>
          <div class="imp-watch-path-row">
            <code class="imp-watch-path-code" id="imp-inbox-path">กำลังโหลดที่อยู่โฟลเดอร์…</code>
            <button type="button" class="btn small" id="imp-copy-path">📋 คัดลอกพาธ</button>
          </div>
          <div class="imp-watch-stats">
            <div class="imp-watch-badges" id="imp-watch-badges"></div>
            <button type="button" class="btn primary small" id="imp-scan-now">⚡ สแกนและดูดไฟล์เดี๋ยวนี้</button>
          </div>
        </div>

        <div class="imp-watch-cfg">
          <div class="imp-options-grid">
            <label class="form-field">
              <span class="field-title">เมื่อพบข้อมูลซ้ำ</span>
              <select id="imp-w-mode">
                <option value="upsert">อัปเดตข้อมูลทับรายการเดิม + เพิ่มคนใหม่</option>
                <option value="skip_existing">ข้ามรายการที่ซ้ำ (เพิ่มเฉพาะคนใหม่)</option>
              </select>
            </label>
            <label class="form-field">
              <span class="field-title">ประเภทสมาชิก</span>
              <select id="imp-w-type">
                <option value="donor">ผู้บริจาค</option>
                <option value="member">สมาชิก</option>
                <option value="organization">องค์กร</option>
              </select>
            </label>
            <label class="form-field">
              <span class="field-title">ติดแท็กกลุ่มอัตโนมัติ</span>
              <input type="text" id="imp-w-tag" placeholder="เช่น ระบบเก่า">
            </label>
          </div>
          <div class="imp-watch-cfg-bottom">
            <label class="check-row"><input type="checkbox" id="imp-w-enabled" checked> <span>เปิดระบบดูดไฟล์อัตโนมัติเป็นระยะ (ทำงานเองทุก 25 วินาทีเมื่อเปิดหน้าเว็บ)</span></label>
            <button type="button" class="btn small" id="imp-w-save">💾 บันทึกตั้งค่า Auto-Import</button>
          </div>
        </div>

        <div class="imp-preview-box">
          <div class="imp-preview-head">
            <strong>🕒 ประวัติการดูดไฟล์อัตโนมัติล่าสุด</strong>
            <button type="button" class="cc-link-btn" id="imp-w-refresh">↻ รีเฟรชสถานะ</button>
          </div>
          <div class="imp-preview-table-wrap" id="imp-watch-history">
            <div class="muted">กำลังโหลดประวัติ…</div>
          </div>
        </div>
      </div>

      <div id="imp-pane-manual" class="${initialTab==='manual'?'':'hidden'}">
        <label class="imp-dropzone" id="imp-dropzone">
          <input type="file" id="imp-file-input" class="imp-file-input" accept=".zip,.json,.jsonl,.ndjson,.txt,.csv,.tsv" multiple>
          <strong id="imp-file-label">📂 คลิกเลือกไฟล์ (.zip, .json, .csv) หรือลากหลายไฟล์มาวางที่นี่</strong>
          <small>รองรับไฟล์ .zip และเลือกหลายไฟล์พร้อมกันได้ (กด Ctrl+คลิก หรือ Ctrl+A) ไม่จำกัดจำนวนรายการ</small>
        </label>

        <div id="imp-file-list-box" class="imp-file-list-box hidden"></div>

        <label class="form-field">
          <span class="field-title">หรือวางข้อมูล JSON / CSV เพิ่มเติมลงในช่องนี้ <span class="opt-tag">(ไม่บังคับ)</span></span>
          <textarea id="imp-raw-text" rows="4" placeholder='วางข้อมูล เช่น {"address":{...},"personal":{"name":"...","tel":"02..."},"source_id":1}{...}' spellcheck="false"></textarea>
        </label>

        <div class="imp-options-grid">
          <label class="form-field">
            <span class="field-title">กรณีพบรหัสเดิมหรือเบอร์โทรซ้ำ</span>
            <select id="imp-mode">
              <option value="upsert" selected>อัปเดตข้อมูลทับรายการเดิม + เพิ่มคนใหม่ (แนะนำ)</option>
              <option value="skip_existing">ข้ามรายการที่ซ้ำ (นำเข้าเฉพาะคนใหม่)</option>
            </select>
          </label>
          <label class="form-field">
            <span class="field-title">ประเภทสมาชิก</span>
            <select id="imp-type">
              <option value="donor" selected>ผู้บริจาค</option>
              <option value="member">สมาชิก</option>
              <option value="organization">องค์กร</option>
            </select>
          </label>
          <label class="form-field">
            <span class="field-title">ติดแท็กกลุ่ม <span class="opt-tag">(ไม่บังคับ)</span></span>
            <input type="text" id="imp-tag" placeholder="เช่น ระบบเก่า">
          </label>
        </div>

        <div id="imp-preview-box" class="imp-preview-box hidden"></div>

        <div id="imp-progress-box" class="imp-progress-box hidden">
          <div class="imp-progress-top">
            <span id="imp-progress-text">กำลังนำเข้าข้อมูล…</span>
            <span id="imp-progress-pct">0%</span>
          </div>
          <div class="progress-line"><div id="imp-progress-bar" class="w-pct-0"></div></div>
        </div>

        <div class="form-actions">
          <button type="button" class="btn" id="imp-cancel-btn">ปิดหน้าต่าง</button>
          <button type="button" class="btn primary" id="imp-submit-btn" disabled>📥 เริ่มนำเข้าข้อมูล</button>
        </div>
      </div>
    `;

    modal('📥 นำเข้าข้อมูลสมาชิก / ผู้บริจาค (Auto-Watch & Multi-File / ZIP)',html,true);

    const paneWatch=$('#imp-pane-watch');
    const paneManual=$('#imp-pane-manual');
    document.querySelectorAll('[data-imp-tab]').forEach(tab=>tab.addEventListener('click',()=>{
      const k=tab.dataset.impTab;
      document.querySelectorAll('[data-imp-tab]').forEach(b=>b.classList.toggle('active',b.dataset.impTab===k));
      paneWatch?.classList.toggle('hidden',k!=='watch');
      paneManual?.classList.toggle('hidden',k!=='manual');
    }));

    // --- Tab 1: Auto-Watch Folder wiring ---
    const inboxPathEl=$('#imp-inbox-path');
    const watchBadgesEl=$('#imp-watch-badges');
    const watchHistEl=$('#imp-watch-history');
    const wModeEl=$('#imp-w-mode');
    const wTypeEl=$('#imp-w-type');
    const wTagEl=$('#imp-w-tag');
    const wEnabledEl=$('#imp-w-enabled');
    let currentInboxPath='';

    const renderWatchStatus=st=>{
      if(!st)return;
      currentInboxPath=st.inbox_path||'';
      if(inboxPathEl)inboxPathEl.textContent=currentInboxPath||'storage/imports/inbox';
      if(wModeEl)wModeEl.value=st.mode||'upsert';
      if(wTypeEl)wTypeEl.value=st.default_type||'donor';
      if(wTagEl)wTagEl.value=st.default_tag||'';
      if(wEnabledEl)wEnabledEl.checked=st.enabled!==false;

      if(watchBadgesEl){
        watchBadgesEl.innerHTML=`
          <span class="cc-tag ${st.enabled!==false?'ok':'muted'}">${st.enabled!==false?'🟢 เปิดดูดอัตโนมัติอยู่':'⚪ ปิดอัตโนมัติชั่วคราว'}</span>
          <span class="cc-tag ${st.inbox_count>0?'warn':'muted'}">📥 รอใน inbox: ${num(st.inbox_count||0)} ไฟล์</span>
          <span class="cc-tag ok">✓ เก็บใน done/: ${num(st.done_count||0)} ไฟล์</span>
          ${st.failed_count>0?`<span class="cc-tag red">⚠️ ผิดพลาด (failed/): ${num(st.failed_count)} ไฟล์</span>`:''}
        `;
      }
      if(watchHistEl){
        const hist=st.history||[];
        if(!hist.length){
          watchHistEl.innerHTML=`<div class="muted">ยังไม่มีประวัติการดูดไฟล์ — ลองวางไฟล์ .json, .csv หรือ .zip ลงในโฟลเดอร์ inbox ด้านบนได้เลย</div>`;
        } else {
          watchHistEl.innerHTML=`
            <table class="imp-preview-table">
              <thead><tr><th>เวลา</th><th>ชื่อไฟล์</th><th>ผลการนำเข้า</th><th>สถานะไฟล์</th></tr></thead>
              <tbody>
                ${hist.map(h=>`<tr>
                  <td>${esc(String(h.at||'').replace('T',' ').slice(0,16))}</td>
                  <td><strong>${esc(h.filename||'')}</strong></td>
                  <td>${h.status==='success'
                    ? `+${num(h.created||0)} ใหม่ · ↻ ${num(h.updated||0)} อัปเดต${h.skipped_duplicate?` · ข้ามซ้ำ ${num(h.skipped_duplicate)}`:''}`
                    : `<span class="cc-tag red">${esc(h.error||'ผิดพลาด')}</span>`}</td>
                  <td><span class="cc-tag ${h.status==='success'?'ok':'red'}">${h.status==='success'?`✓ ย้ายไป done/`:`⚠️ ย้ายไป failed/`}</span></td>
                </tr>`).join('')}
              </tbody>
            </table>
          `;
        }
      }
    };

    const loadWatchStatus=async()=>{
      try{
        const r=await api('watch-import');
        renderWatchStatus(r.status);
      }catch(err){
        if(watchHistEl)watchHistEl.innerHTML=`<span class="cc-tag red">${esc(err.message)}</span>`;
      }
    };
    loadWatchStatus();

    $('#imp-copy-path')?.addEventListener('click',async()=>{
      if(!currentInboxPath)return;
      try{
        await navigator.clipboard.writeText(currentInboxPath);
        toast('คัดลอกที่อยู่โฟลเดอร์ inbox แล้ว วางใน File Explorer ได้เลย');
      }catch(_){
        toast(currentInboxPath);
      }
    });

    $('#imp-w-refresh')?.addEventListener('click',loadWatchStatus);

    $('#imp-w-save')?.addEventListener('click',async e=>{
      const b=e.currentTarget;b.disabled=true;
      try{
        const r=await api('watch-import',{},'POST',{
          op:'save_settings',
          enabled:!!wEnabledEl?.checked,
          mode:wModeEl?.value||'upsert',
          default_type:wTypeEl?.value||'donor',
          default_tag:wTagEl?.value.trim()||'',
        });
        renderWatchStatus(r.status);
        toast('บันทึกการตั้งค่า Auto-Watch Folder เรียบร้อย');
      }catch(err){toast(err.message,true);}
      finally{b.disabled=false;}
    });

    $('#imp-scan-now')?.addEventListener('click',async e=>{
      const b=e.currentTarget;b.disabled=true;
      const orig=b.textContent;
      b.textContent='⏳ กำลังสแกนและนำเข้า…';
      try{
        const r=await api('watch-import',{},'POST',{op:'scan'});
        renderWatchStatus(r.status);
        if(r.processed_files>0){
          delete state.options.contacts;
          delete state.optionItems.contacts;
          toast(`✓ ดูดไฟล์สำเร็จ ${num(r.processed_files)} ไฟล์ (เพิ่มใหม่ ${num(r.created)} · อัปเดต ${num(r.updated)} รายการ)`);
          if(state.module==='contacts')render();
        } else {
          toast('สแกนแล้ว ยังไม่มีไฟล์ใหม่ในโฟลเดอร์ inbox');
        }
      }catch(err){toast(err.message,true);}
      finally{b.disabled=false;b.textContent=orig;}
    });

    // --- Tab 2: Manual Multi-File + ZIP + Paste wiring ---
    const dropzone=$('#imp-dropzone');
    const fileInput=$('#imp-file-input');
    const fileLabel=$('#imp-file-label');
    const fileListBox=$('#imp-file-list-box');
    const rawTextEl=$('#imp-raw-text');
    const modeEl=$('#imp-mode');
    const typeEl=$('#imp-type');
    const tagEl=$('#imp-tag');
    const previewBox=$('#imp-preview-box');
    const progressBox=$('#imp-progress-box');
    const progressText=$('#imp-progress-text');
    const progressPct=$('#imp-progress-pct');
    const progressBar=$('#imp-progress-bar');
    const submitBtn=$('#imp-submit-btn');
    const cancelBtn=$('#imp-cancel-btn');

    let fileEntries=[];
    let parsedItems=[];

    const renderFileList=()=>{
      if(!fileEntries.length){
        fileListBox.classList.add('hidden');
        fileListBox.innerHTML='';
        fileLabel.textContent='📂 คลิกเลือกไฟล์ (.zip, .json, .csv) หรือลากหลายไฟล์มาวางที่นี่';
        return;
      }
      fileLabel.textContent=`📂 เลือกไว้แล้ว ${num(fileEntries.length)} ไฟล์ (คลิกหรือลากไฟล์มาวางเพิ่มได้อีก)`;
      fileListBox.classList.remove('hidden');
      fileListBox.innerHTML=`
        <div class="imp-file-list-head">
          <span>📄 ไฟล์ที่เลือก (${num(fileEntries.length)} ไฟล์)</span>
          <button type="button" class="cc-link-btn" id="imp-clear-files">ล้างไฟล์ทั้งหมด</button>
        </div>
        <div class="imp-file-chips">
          ${fileEntries.map((fe,idx)=>`<div class="imp-file-row">
            <div class="imp-file-row-left">
              <span class="imp-file-name">${fe.isZip?'📦':'📄'} ${esc(fe.name)}</span>
              <span class="muted">(${esc(fe.sizeKB)} KB${fe.subFileCount?` · แตกไฟล์ย่อย ${num(fe.subFileCount)} ไฟล์`:''})</span>
              ${fe.error
                ? `<span class="cc-tag red">⚠️ ${esc(fe.error)}</span>`
                : `<span class="cc-tag ok">✓ ${num(fe.validCount)} รายการ</span>`}
            </div>
            <button type="button" class="imp-file-remove" data-rm-file="${idx}" title="เอาไฟล์นี้ออก">✕</button>
          </div>`).join('')}
        </div>
      `;
      $('#imp-clear-files',fileListBox)?.addEventListener('click',()=>{
        fileEntries=[];
        if(fileInput)fileInput.value='';
        recomputeAll();
      });
      fileListBox.querySelectorAll('[data-rm-file]').forEach(btn=>btn.addEventListener('click',()=>{
        const idx=Number(btn.dataset.rmFile);
        fileEntries.splice(idx,1);
        recomputeAll();
      }));
    };

    const recomputeAll=()=>{
      renderFileList();
      const combined=[];
      for(const fe of fileEntries){
        if(fe.items?.length){
          for(const it of fe.items)combined.push(it);
        }
      }

      const pasted=rawTextEl?.value.trim()||'';
      let pasteErr='';
      if(pasted){
        try{
          const pItems=parseImportRawClient(pasted);
          for(const it of pItems)combined.push(it);
        }catch(err){
          pasteErr=err.message;
        }
      }

      parsedItems=combined;
      if(!combined.length){
        if(pasteErr){
          previewBox.classList.remove('hidden');
          previewBox.innerHTML=`<span class="cc-tag red">⚠️ ข้อความที่วาง: ${esc(pasteErr)}</span>`;
        } else if(fileEntries.length){
          previewBox.classList.remove('hidden');
          previewBox.innerHTML=`<span class="cc-tag warn">⚠️ ไม่พบรายชื่อที่สามารถนำเข้าได้จากไฟล์ที่เลือก</span>`;
        } else {
          previewBox.classList.add('hidden');
        }
        submitBtn.disabled=true;
        submitBtn.textContent='📥 เริ่มนำเข้าข้อมูล';
        return;
      }

      const previews=[];
      let validCount=0;
      for(const it of combined){
        const p=previewImportItemClient(it);
        if(p){
          validCount++;
          if(previews.length<5)previews.push(p);
        }
      }

      if(!validCount){
        previewBox.classList.remove('hidden');
        previewBox.innerHTML=`<span class="cc-tag warn">⚠️ ไม่พบรายชื่อที่สามารถนำเข้าได้ กรุณาตรวจสอบรูปแบบข้อมูล</span>`;
        submitBtn.disabled=true;
        submitBtn.textContent='📥 เริ่มนำเข้าข้อมูล';
        return;
      }

      const srcParts=[];
      if(fileEntries.length)srcParts.push(`${num(fileEntries.length)} ไฟล์`);
      if(pasted && !pasteErr)srcParts.push('ข้อความที่วาง');

      previewBox.classList.remove('hidden');
      previewBox.innerHTML=`
        <div class="imp-preview-head">
          <span><strong class="cc-tag ok">✓ รวมพร้อมนำเข้า ${num(validCount)} รายการ</strong> ${srcParts.length?`<span class="muted">(จาก ${esc(srcParts.join(' + '))})</span>`:''}</span>
          <span class="muted">ตัวอย่าง ${num(previews.length)} รายการแรก</span>
        </div>
        <div class="imp-preview-table-wrap">
          <table class="imp-preview-table">
            <thead><tr><th>รหัสเดิม</th><th>ชื่อ-นามสกุล</th><th>เบอร์โทรศัพท์</th><th>จังหวัด</th><th>ที่อยู่จัดส่ง (ประกอบอัตโนมัติ)</th></tr></thead>
            <tbody>
              ${previews.map(p=>`<tr>
                <td>${esc(p.legacy_id||'—')}</td>
                <td><strong>${esc(p.name)}</strong></td>
                <td>${esc(p.phone||'—')}</td>
                <td>${esc(p.province||'—')}</td>
                <td>${esc(p.address||'—')}</td>
              </tr>`).join('')}
            </tbody>
          </table>
        </div>
      `;
      submitBtn.disabled=false;
      submitBtn.textContent=`📥 นำเข้าข้อมูลรวม ${num(validCount)} รายการ${fileEntries.length>1?` (${num(fileEntries.length)} ไฟล์)`:''}`;
    };

    const readOneFile=file=>new Promise(resolve=>{
      const sizeKB=(file.size/1024).toFixed(1);
      const isZip=/\.zip$/i.test(file.name);
      const reader=new FileReader();
      reader.onload=async()=>{
        try{
          let items=[],subFileCount=0;
          if(isZip){
            const z=await extractZipItemsClient(reader.result);
            items=z.items;
            subFileCount=z.subFileCount;
          } else {
            items=parseImportRawClient(String(reader.result||''));
          }
          let validCount=0;
          for(const it of items){if(previewImportItemClient(it))validCount++;}
          resolve({
            key:`${file.name}:${file.size}:${file.lastModified}`,
            name:file.name,
            sizeKB,
            isZip,
            subFileCount,
            items,
            validCount,
            error:validCount===0?'ไม่พบข้อมูลสมาชิกในไฟล์นี้':'',
          });
        }catch(err){
          resolve({
            key:`${file.name}:${file.size}:${file.lastModified}`,
            name:file.name,
            sizeKB,
            isZip,
            subFileCount:0,
            items:[],
            validCount:0,
            error:err.message||'อ่านรูปแบบไม่ได้',
          });
        }
      };
      reader.onerror=()=>resolve({
        key:`${file.name}:${file.size}:${file.lastModified}`,
        name:file.name,
        sizeKB,
        isZip,
        subFileCount:0,
        items:[],
        validCount:0,
        error:'ไม่สามารถอ่านไฟล์ได้',
      });
      if(isZip)reader.readAsArrayBuffer(file);
      else reader.readAsText(file,'UTF-8');
    });

    const loadSelectedFiles=async fileList=>{
      const files=Array.from(fileList||[]);
      if(!files.length)return;
      fileLabel.textContent=`📄 กำลังอ่านข้อมูลจาก ${num(files.length)} ไฟล์…`;
      const results=await Promise.all(files.map(readOneFile));
      const existingByKey=new Map(fileEntries.map((fe,i)=>[fe.key,i]));
      for(const res of results){
        if(existingByKey.has(res.key)){
          fileEntries[existingByKey.get(res.key)]=res;
        } else {
          existingByKey.set(res.key,fileEntries.length);
          fileEntries.push(res);
        }
      }
      if(fileInput)fileInput.value='';
      recomputeAll();
    };

    fileInput?.addEventListener('change',e=>loadSelectedFiles(e.target.files));
    dropzone?.addEventListener('dragover',e=>{e.preventDefault();dropzone.classList.add('drag-over');});
    dropzone?.addEventListener('dragleave',()=>dropzone.classList.remove('drag-over'));
    dropzone?.addEventListener('drop',e=>{
      e.preventDefault();
      dropzone.classList.remove('drag-over');
      if(e.dataTransfer?.files?.length)loadSelectedFiles(e.dataTransfer.files);
    });

    let pasteTimer;
    rawTextEl?.addEventListener('input',()=>{
      clearTimeout(pasteTimer);
      pasteTimer=setTimeout(recomputeAll,200);
    });

    cancelBtn?.addEventListener('click',closeModal);

    submitBtn?.addEventListener('click',async()=>{
      if(!parsedItems.length)return;
      submitBtn.disabled=true;
      cancelBtn.disabled=true;
      rawTextEl.disabled=true;
      progressBox.classList.remove('hidden');

      const chunkSize=parsedItems.length>2000?1000:300;
      const total=parsedItems.length;
      let done=0,sumCreated=0,sumUpdated=0,sumSkippedDup=0,sumSkippedEmpty=0;

      try{
        for(let offset=0;offset<total;offset+=chunkSize){
          const batch=parsedItems.slice(offset,offset+chunkSize);
          const res=await api('import-contacts',{},'POST',{
            items:batch,
            mode:modeEl?.value||'upsert',
            default_type:typeEl?.value||'donor',
            default_tag:tagEl?.value.trim()||'',
          });
          const st=res.stats||{};
          sumCreated+=Number(st.created||0);
          sumUpdated+=Number(st.updated||0);
          sumSkippedDup+=Number(st.skipped_duplicate||0);
          sumSkippedEmpty+=Number(st.skipped_empty||0);
          done=Math.min(total,offset+batch.length);
          const pct=Math.min(100,Math.round((done/total)*100));
          progressText.textContent=`กำลังนำเข้าข้อมูล… ${num(done)} / ${num(total)} รายการ`;
          progressPct.textContent=`${pct}%`;
          progressBar.className=`w-pct-${pct}`;
        }

        delete state.options.contacts;
        delete state.optionItems.contacts;
        closeModal();
        const parts=[];
        if(sumCreated>0)parts.push(`เพิ่มใหม่ ${num(sumCreated)} รายการ`);
        if(sumUpdated>0)parts.push(`อัปเดตข้อมูลเดิม ${num(sumUpdated)} รายการ`);
        if(sumSkippedDup>0)parts.push(`ข้ามรายการซ้ำ ${num(sumSkippedDup)} รายการ`);
        if(sumSkippedEmpty>0)parts.push(`ข้ามรายการว่าง ${num(sumSkippedEmpty)} รายการ`);
        toast(`✓ นำเข้าข้อมูลสำเร็จ (${parts.join(' · ')||'ครบถ้วน'})`);
        if(state.module!=='contacts')navigate('contacts');
        else render();
      }catch(err){
        toast(err.message,true);
        submitBtn.disabled=false;
        cancelBtn.disabled=false;
        rawTextEl.disabled=false;
      }
    });
  }
  async function fieldHTML(k,field,value='',editing=false,forModule='',recordId='',fullRecord=null){
    if(forModule==='donations' && k==='hadeeya_qty')return '';
    if(forModule==='donations' && k==='hadeeya_id'){
      await optionNames('hadeeya').catch(()=>({}));
      const initItems=(Array.isArray(fullRecord?.hadeeya_items)&&fullRecord.hadeeya_items.length)
        ?fullRecord.hadeeya_items.map(x=>({hadeeya_id:String(x.hadeeya_id),qty:Math.max(1,Number(x.qty||1))}))
        :(value?[{hadeeya_id:String(value),qty:Math.max(1,Number(fullRecord?.hadeeya_qty||1))}]:[]);
      const totalInitQty=initItems.reduce((s,x)=>s+Math.max(1,Number(x.qty||1)),0);
      return `<div class="form-field field-full">
        <div class="mh-widget" data-init="${esc(JSON.stringify(initItems))}">
          <div class="field-title" style="display:flex;align-items:center;justify-content:space-between;width:100%">
            <span style="display:inline-flex;align-items:center;gap:4px">${esc(field.label)} <span class="opt-tag">(ไม่บังคับ · เลือกเพิ่มได้หลายรายการ)</span></span>
            <span class="pill green mh-count-badge ${initItems.length?'':'hidden'}">เลือกแล้ว ${num(initItems.length)} รายการ (${num(totalInitQty)} ชิ้น)</span>
          </div>
          <div class="relation-picker mh-picker">
            <span class="relation-icon" aria-hidden="true">⌕</span>
            <input type="text" class="relation-search mh-search-input" autocomplete="off" placeholder="คลิกเพื่อค้นหาและเพิ่มของฮาดียะห์ (เลือกเพิ่มได้หลายรายการ)…">
            <div class="relation-results mh-results hidden"></div>
          </div>
          <div class="mh-selected-list"></div>
          <input type="hidden" name="hadeeya_items_json" class="mh-json-input" value="${esc(JSON.stringify(initItems))}">
          <input type="hidden" id="f_hadeeya_id" name="hadeeya_id" value="${esc(initItems[0]?.hadeeya_id||'')}">
          <input type="hidden" id="f_hadeeya_qty" name="hadeeya_qty" value="${esc(totalInitQty)}">
        </div>
      </div>`;
    }
    const type=field.type;let input='';const id='f_'+k;const required=field.required?'required':'';
    const isReadonly=Boolean(field.readonly || (editing && field.readonly_on_edit));
    const ph=(editing && field.readonly_on_edit)?'แก้ไขยอดได้ที่ปุ่ม "ปรับสต็อก" ในตาราง':(field.placeholder||('กรอก'+field.label+'…'));
    let reqTag=field.required?`<span class="req-star" title="จำเป็นต้องกรอก">*</span>`:`<span class="opt-tag">(ไม่บังคับ)</span>`;
    if(field.auto_code)reqTag=`<span class="opt-tag" style="color:var(--accent-text);border-color:rgba(162,187,59,.4);background:rgba(162,187,59,.12)">(เว้นว่างเพื่อรันอัตโนมัติ)</span>`;
    else if(editing && field.readonly_on_edit)reqTag=`<span class="opt-tag">(ปรับยอดที่ปุ่ม ปรับสต็อก)</span>`;
    else if(field.readonly)reqTag=`<span class="opt-tag">(อัตโนมัติ)</span>`;

    if(type==='relation'){
      if(value&&!state.options[field.module]?.[value]&&roleAllows(field.module)){
        await optionNames(field.module).catch(()=>({}));
        if(!state.options[field.module]?.[value]){
          const one=await api('record',{module:field.module,id:value}).catch(()=>null);
          const rec=one?.record;
          if(rec){
            const lbl=rec.name||rec.title||rec.lot_code||rec.barcode||rec.tracking_no||rec.id;
            state.options[field.module]=state.options[field.module]||{};
            state.optionItems[field.module]=state.optionItems[field.module]||{};
            state.options[field.module][value]=lbl;
            state.optionItems[field.module][value]=rec;
          }
        }
      }
      const known=state.options[field.module]?.[value] || (value?String(value):'');
      const canQuickAdd=(field.module==='contacts'&&roleAllows('contacts',true));
      const quickAddBtn=canQuickAdd?`<button type="button" class="btn small relation-quick-add-btn" data-target="${id}" data-rel="${esc(field.module)}" style="font-size:11px;padding:2px 8px;min-height:22px;margin-left:auto;font-weight:750;color:var(--accent-text);border-color:rgba(162,187,59,.4);background:rgba(162,187,59,.1)">＋ สร้างผู้บริจาคใหม่</button>`:'';
      input=`<div class="relation-picker">
        <span class="relation-icon" aria-hidden="true">⌕</span>
        <input type="hidden" id="${id}" name="${esc(k)}" value="${esc(value)}">
        <input class="relation-search" data-rel="${esc(field.module)}" data-for-module="${esc(forModule)}" data-current-id="${esc(recordId)}" data-current-val="${esc(value)}" data-target="${id}" autocomplete="off" placeholder="${esc(field.placeholder||'คลิกเพื่อเลือก หรือพิมพ์ชื่อ/รหัสเพื่อค้นหา…')}" value="${esc(known)}">
        <button type="button" class="relation-clear ${value?'':'hidden'}" title="ล้างค่าที่เลือก" aria-label="ล้างค่า">×</button>
        <div class="relation-results hidden"></div>
      </div>`;
      return `<label class="form-field" for="${id}"><div class="field-title" style="display:flex;align-items:center;justify-content:space-between;width:100%"><span style="display:inline-flex;align-items:center;gap:4px">${esc(field.label)} ${reqTag}</span>${quickAddBtn}</div>${input}</label>`;
    } else if(type==='select'){
      const selPh=field.placeholder||'— เลือกรายการ —';
      input=`<select id="${id}" name="${esc(k)}" ${required}><option value="">${esc(selPh)}</option>${Object.entries(field.options).map(([key,text])=>`<option value="${esc(key)}" ${String(value)===key?'selected':''}>${esc(text)}</option>`).join('')}</select>`;
    } else if(type==='textarea'){
      input=`<textarea id="${id}" name="${esc(k)}" placeholder="${esc(ph)}" ${required}>${esc(value)}</textarea>`;
    } else if(type==='money'){
      input=`<div class="money-input-wrap"><span class="money-prefix">฿</span><input id="${id}" name="${esc(k)}" type="number" step="0.01" min="0" placeholder="${esc(field.placeholder||'0.00')}" value="${value===''?'':esc((Number(value)/100).toFixed(2))}" ${required}></div>`;
    } else {
      input=`<input id="${id}" name="${esc(k)}" type="${type==='date'?'date':type==='email'?'email':type==='integer'?'number':'text'}" placeholder="${esc(ph)}" value="${esc(value)}" ${type==='integer'?'min="0"':''} ${required} ${isReadonly?'disabled':''}>`;
    }
    return `<label class="form-field ${type==='textarea'?'field-full':''}" for="${id}"><span class="field-title">${esc(field.label)} ${reqTag}</span>${input}</label>`;
  }
  function showInlineContactCreator(picker, target, input, initialText=''){
    const fieldWrap = picker.closest('.form-field') || picker.parentElement;
    const gridWrap = fieldWrap.parentElement || fieldWrap;
    let existingBox = gridWrap.querySelector('.inline-contact-box');
    if(existingBox){
      existingBox.remove();
      return;
    }
    const isDigits = /^[\d\s+-]+$/.test(initialText.trim());
    const defaultPhone = isDigits ? initialText.trim() : '';
    const defaultName = isDigits ? '' : initialText.trim();

    const boxHtml = `
      <div class="inline-contact-box">
        <div class="inline-contact-head">
          <div class="inline-contact-title-wrap">
            <span class="inline-contact-badge">＋ ผู้บริจาคใหม่</span>
            <span class="inline-contact-sub">บันทึกพร้อมรายการบริจาคอัตโนมัติ</span>
          </div>
          <button type="button" class="btn small ghost inline-contact-close" id="inline-con-close" title="ยกเลิกและกลับไปค้นหาผู้บริจาคเดิม">← กลับไปค้นหาเดิม</button>
        </div>
        <div class="inline-contact-grid">
          <label class="form-field" style="margin:0"><span class="field-title">เบอร์โทรศัพท์ <span class="req-star">*</span></span><input id="quick-con-phone" type="tel" value="${esc(defaultPhone)}" placeholder="เช่น 081-234-5678 (กรอกเบอร์ก่อน)" required autocomplete="off"></label>
          <label class="form-field" style="margin:0"><span class="field-title">ชื่อ-นามสกุล / นามแฝง <span class="req-star">*</span></span><input id="quick-con-name" value="${esc(defaultName)}" placeholder="เช่น คุณสมชาย ใจดี" required autocomplete="off"></label>
          <label class="form-field inline-contact-addr" style="margin:0"><span class="field-title">ที่อยู่จัดส่งพัสดุ <span class="opt-tag">(เว้นว่างได้ เพื่อให้ Call Center โทรสอบถาม)</span></span><input id="quick-con-address" placeholder="บ้านเลขที่ ถนน แขวง/ตำบล เขต/อำเภอ" autocomplete="off"></label>
          <label class="form-field" style="margin:0"><span class="field-title">จังหวัด</span><input id="quick-con-province" placeholder="เช่น กรุงเทพฯ" autocomplete="off"></label>
        </div>
      </div>
    `;

    fieldWrap.insertAdjacentHTML('afterend', boxHtml);
    fieldWrap.classList.add('hidden');
    const box = gridWrap.querySelector('.inline-contact-box');

    const nameInput = box.querySelector('#quick-con-name');
    const phoneInput = box.querySelector('#quick-con-phone');
    const addrInput = box.querySelector('#quick-con-address');
    const provInput = box.querySelector('#quick-con-province');

    if(phoneInput){
      if(phoneInput.value)phoneInput.value=formatThaiPhoneAsYouType(phoneInput.value);
      phoneInput.addEventListener('input',()=>applyPhoneMask(phoneInput));
      phoneInput.addEventListener('blur',()=>{phoneInput.value=formatThaiPhone(phoneInput.value);});
    }

    addrInput?.addEventListener('input', () => {
      const p = detectThaiProvince(addrInput.value);
      if(p && provInput && !provInput.value.trim()) provInput.value = p;
    });

    const closeBox = () => { box.remove(); fieldWrap.classList.remove('hidden'); input.focus(); };
    box.querySelector('#inline-con-close')?.addEventListener('click', closeBox);

    setTimeout(() => {
      if(!defaultPhone || defaultPhone.replace(/\D+/g,'').length < 9){
        phoneInput.focus();
        const len = phoneInput.value.length;
        if(typeof phoneInput.setSelectionRange === 'function') phoneInput.setSelectionRange(len, len);
      } else if(!defaultName) nameInput.focus();
      else addrInput.focus();
    }, 50);
  }
  function wireMultiHadeeyaWidgets(rootEl,opts={}){
    rootEl.querySelectorAll('.mh-widget').forEach(widget=>{
      const searchInput=widget.querySelector('.mh-search-input');
      const resultsBox=widget.querySelector('.mh-results');
      const listBox=widget.querySelector('.mh-selected-list');
      const jsonInput=widget.querySelector('.mh-json-input');
      const primaryIdInput=widget.querySelector('#f_hadeeya_id');
      const totalQtyInput=widget.querySelector('#f_hadeeya_qty');
      const badgeEl=widget.querySelector('.mh-count-badge');
      const customLabels=opts.customLabels||{};

      let items=[];
      try{items=JSON.parse(widget.dataset.init||jsonInput?.value||'[]')||[];}catch(_){items=[];}

      const syncAll=()=>{
        const cleaned=items.filter(x=>x&&x.hadeeya_id).map(x=>({
          hadeeya_id:String(x.hadeeya_id),
          qty:Math.max(1,Math.min(99999,Number(x.qty||1)))
        }));
        items=cleaned;
        if(jsonInput)jsonInput.value=JSON.stringify(cleaned);
        if(primaryIdInput)primaryIdInput.value=cleaned[0]?.hadeeya_id||'';
        const sumQty=cleaned.reduce((s,x)=>s+x.qty,0);
        if(totalQtyInput)totalQtyInput.value=String(sumQty);
        if(badgeEl){
          badgeEl.classList.toggle('hidden',cleaned.length===0);
          badgeEl.textContent=`เลือกแล้ว ${num(cleaned.length)} รายการ (${num(sumQty)} ชิ้น)`;
        }
        listBox.innerHTML=cleaned.map((it,idx)=>{
          const hName=state.options.hadeeya?.[it.hadeeya_id]||it.hadeeya_id;
          return `<div class="mh-item-row" data-idx="${idx}">
            <div class="mh-item-info">
              <span class="mh-item-gift" aria-hidden="true">🎁</span>
              <span class="mh-item-name" title="${esc(hName)}">${esc(hName)}</span>
            </div>
            <div class="mh-item-controls">
              <button type="button" class="mh-step-btn" data-mh-dec="${idx}" title="ลดจำนวน">−</button>
              <input type="number" class="mh-qty-input" data-mh-qty="${idx}" min="1" max="99999" value="${esc(it.qty)}">
              <button type="button" class="mh-step-btn" data-mh-inc="${idx}" title="เพิ่มจำนวน">＋</button>
              <span class="mh-unit-lbl">ชิ้น</span>
              <button type="button" class="mh-remove-btn" data-mh-rm="${idx}" title="ลบรายการนี้" aria-label="ลบรายการนี้">×</button>
            </div>
          </div>`;
        }).join('');

        listBox.querySelectorAll('[data-mh-dec]').forEach(b=>b.addEventListener('click',()=>{
          const i=Number(b.dataset.mhDec);
          if(!items[i])return;
          if(items[i].qty>1)items[i].qty--;
          else items.splice(i,1);
          syncAll();
        }));
        listBox.querySelectorAll('[data-mh-inc]').forEach(b=>b.addEventListener('click',()=>{
          const i=Number(b.dataset.mhInc);
          if(!items[i])return;
          items[i].qty=Math.min(99999,items[i].qty+1);
          syncAll();
        }));
        listBox.querySelectorAll('[data-mh-qty]').forEach(inp=>inp.addEventListener('change',()=>{
          const i=Number(inp.dataset.mhQty);
          if(!items[i])return;
          items[i].qty=Math.max(1,Math.min(99999,parseInt(inp.value,10)||1));
          syncAll();
        }));
        listBox.querySelectorAll('[data-mh-rm]').forEach(b=>b.addEventListener('click',()=>{
          const i=Number(b.dataset.mhRm);
          items.splice(i,1);
          syncAll();
        }));

        if(typeof opts.onChange==='function')opts.onChange(cleaned);
      };

      resultsBox?.addEventListener('mousedown',e=>e.preventDefault());
      let timer;
      const openDropdown=async(kw='')=>{
        try{
          await optionNames('hadeeya').catch(()=>({}));
          const q=kw.trim().toLowerCase();
          let all=Object.entries(state.options.hadeeya||{});
          if(q){
            all=all.filter(([hid,nm])=>{
              const label=(customLabels[hid]||nm||'').toLowerCase();
              return label.includes(q)||hid.toLowerCase().includes(q);
            });
          }
          const slice=all.slice(0,80);
          const pickedMap=new Map(items.map(x=>[x.hadeeya_id,x.qty]));
          resultsBox.innerHTML=slice.length?slice.map(([hid,nm])=>{
            const curQ=pickedMap.get(hid)||0;
            const disp=customLabels[hid]||nm;
            return `<button type="button" class="relation-option" data-mh-pick="${esc(hid)}" data-mh-name="${esc(nm)}">
              <span class="relation-opt-main"><strong>${esc(disp)}</strong>${curQ>0?`<small class="relation-opt-phone">✓ เลือกไว้แล้ว ${num(curQ)} ชิ้น (คลิกเพื่อบวกเพิ่ม +1)</small>`:''}</span>
              <small class="relation-opt-id">＋ เพิ่ม</small>
            </button>`;
          }).join(''):'<div class="relation-empty">ไม่พบรายการฮาดียะห์ที่ตรงกัน</div>';
          resultsBox.classList.remove('hidden');
          resultsBox.querySelectorAll('[data-mh-pick]').forEach(btn=>btn.addEventListener('click',()=>{
            const hid=btn.dataset.mhPick;
            const nm=btn.dataset.mhName;
            if(nm){
              state.options.hadeeya=state.options.hadeeya||{};
              state.options.hadeeya[hid]=nm;
            }
            const ex=items.find(x=>x.hadeeya_id===hid);
            if(ex)ex.qty=Math.min(99999,ex.qty+1);
            else items.push({hadeeya_id:hid,qty:1});
            searchInput.value='';
            resultsBox.classList.add('hidden');
            const stEl=rootEl.querySelector('#f_hadeeya_status');
            if(stEl && (!stEl.value || stEl.value==='no_hadeeya'))stEl.value='contacting';
            syncAll();
          }));
        }catch(_){
          resultsBox.innerHTML='<div class="relation-empty">โหลดรายการไม่ได้</div>';
          resultsBox.classList.remove('hidden');
        }
      };

      searchInput?.addEventListener('focus',()=>openDropdown(searchInput.value));
      searchInput?.addEventListener('input',()=>{
        clearTimeout(timer);
        timer=setTimeout(()=>openDropdown(searchInput.value),150);
      });
      searchInput?.addEventListener('blur',()=>setTimeout(()=>resultsBox?.classList.add('hidden'),200));

      syncAll();
    });
  }
  function wireRelationSearch(form){
    form.querySelectorAll('.relation-quick-add-btn').forEach(btn => {
      btn.addEventListener('click', e => {
        e.preventDefault(); e.stopPropagation();
        const target = form.querySelector('#' + btn.dataset.target);
        const searchInput = form.querySelector('.relation-search[data-target="' + btn.dataset.target + '"]');
        const picker = searchInput?.parentElement;
        if(picker && target && searchInput){
          showInlineContactCreator(picker, target, searchInput, searchInput.value.trim());
        }
      });
    });

    form.querySelectorAll('.relation-search').forEach(input=>{
      let t;const target=$('#'+input.dataset.target,form);
      const picker=input.parentElement;
      const results=picker.querySelector('.relation-results');
      const clearBtn=picker.querySelector('.relation-clear');
      const syncClear=()=>clearBtn?.classList.toggle('hidden',!target.value && !input.value);
      clearBtn?.addEventListener('click',e=>{
        e.preventDefault();e.stopPropagation();
        target.value='';input.value='';syncClear();input.focus();
      });
      results.addEventListener('mousedown',e=>e.preventDefault());
      const loadOptions=async(q)=>{
        try{
          const r=await api('options',{
            module:input.dataset.rel,
            q,
            for_module:input.dataset.forModule||'',
            current_id:input.dataset.currentId||'',
            current_donation_id:input.dataset.currentVal||''
          });
          const isContacts=(input.dataset.rel==='contacts');
          let createBtnHtml='';
          if(isContacts && roleAllows('contacts',true)){
            createBtnHtml=`<div class="relation-inline-create-wrap"><button type="button" class="btn small primary relation-inline-create-btn">＋ สร้างผู้บริจาคใหม่ทันที${q?` "${esc(q)}"`:''}</button></div>`;
          }
          results.innerHTML=(r.items.length?r.items.map(o=>`<button type="button" class="relation-option" data-id="${esc(o.id)}" data-name="${esc(o.name)}" data-phone="${esc(o.phone||'')}" data-hadeeya="${esc(o.hadeeya_id||'')}" data-hqty="${esc(o.hadeeya_qty||1)}" data-shipnote="${esc(o.shipping_note||'')}">
            <span class="relation-opt-main"><strong>${esc(o.name)}</strong>${o.phone?`<small class="relation-opt-phone">📞 ${esc(o.phone)}</small>`:''}</span>
            <small class="relation-opt-id">${esc(o.id.slice(0,11))}</small>
          </button>`).join(''):'<div class="relation-empty">ไม่พบข้อมูลที่ตรงกัน</div>')+createBtnHtml;
          results.classList.remove('hidden');

          results.querySelector('.relation-inline-create-btn')?.addEventListener('click',e=>{
            e.preventDefault();e.stopPropagation();
            results.classList.add('hidden');
            showInlineContactCreator(picker,target,input,q);
          });

          results.querySelectorAll('[data-id]').forEach(btn=>btn.addEventListener('click',async()=>{
            target.value=btn.dataset.id;input.value=btn.dataset.phone?`${btn.dataset.name} (${btn.dataset.phone})`:btn.dataset.name;results.classList.add('hidden');syncClear();
            if(input.dataset.rel==='donations'){
              if(btn.dataset.shipnote){
                const noteEl=$('#f_note',form);
                if(noteEl && !noteEl.value.trim()){
                  noteEl.value=btn.dataset.shipnote;
                }
              }
              const hadInput=$('#f_hadeeya_id',form);
              if(btn.dataset.hadeeya && hadInput){
                hadInput.value=btn.dataset.hadeeya;
                await optionNames('hadeeya').catch(()=>({}));
                const hadName=state.options.hadeeya?.[btn.dataset.hadeeya]||btn.dataset.hadeeya;
                const hadSearch=hadInput.parentElement?.querySelector('.relation-search');
                if(hadSearch)hadSearch.value=hadName;
                hadInput.parentElement?.querySelector('.relation-clear')?.classList.remove('hidden');
                const qtyEl=$('#f_quantity',form);
                if(qtyEl && (!qtyEl.value || Number(qtyEl.value)<=1)){
                  qtyEl.value=btn.dataset.hqty||'1';
                }
                const lotInput=$('#f_lot_id',form);
                if(lotInput){
                  await optionNames('stock_lots').catch(()=>({}));
                  const fifoLot=Object.values(state.optionItems.stock_lots||{}).find(l=>l.hadeeya_id===btn.dataset.hadeeya && Number(l.quantity||0)>0);
                  if(fifoLot){
                    lotInput.value=fifoLot.id;
                    const lotSearch=lotInput.parentElement?.querySelector('.relation-search');
                    if(lotSearch)lotSearch.value=fifoLot.name;
                    lotInput.parentElement?.querySelector('.relation-clear')?.classList.remove('hidden');
                  }
                }
                toast('ดึงข้อมูลฮาดียะห์, ล็อตสินค้า และที่อยู่จัดส่งจากรายการบริจาคให้อัตโนมัติ');
              }
            }
            if(input.dataset.rel==='hadeeya'){
              const stEl=$('#f_hadeeya_status',form);
              if(stEl && (!stEl.value || stEl.value==='no_hadeeya'))stEl.value='contacting';
              const hQtyEl=$('#f_hadeeya_qty',form);
              if(hQtyEl && (!hQtyEl.value || Number(hQtyEl.value)<=0))hQtyEl.value='1';
              const lotInput=$('#f_lot_id',form);
              if(lotInput && !lotInput.value){
                await optionNames('stock_lots').catch(()=>({}));
                const fifoLot=Object.values(state.optionItems.stock_lots||{}).find(l=>l.hadeeya_id===btn.dataset.id && Number(l.quantity||0)>0);
                if(fifoLot){
                  lotInput.value=fifoLot.id;
                  const lotSearch=lotInput.parentElement?.querySelector('.relation-search');
                  if(lotSearch)lotSearch.value=fifoLot.name;
                  lotInput.parentElement?.querySelector('.relation-clear')?.classList.remove('hidden');
                }
              }
            }
            if(input.dataset.rel==='stock_lots' && btn.dataset.hadeeya){
              const hInput=$('#f_hadeeya_id',form);
              if(hInput && !hInput.value){
                hInput.value=btn.dataset.hadeeya;
                const hSearch=hInput.parentElement?.querySelector('.relation-search');
                if(hSearch && state.options.hadeeya?.[btn.dataset.hadeeya]){
                  hSearch.value=state.options.hadeeya[btn.dataset.hadeeya];
                  hInput.parentElement?.querySelector('.relation-clear')?.classList.remove('hidden');
                }
              }
            }
          }));
        }catch(e){results.innerHTML='<div class="relation-empty">ค้นหาไม่ได้</div>';results.classList.remove('hidden');}
      };
      input.addEventListener('focus',()=>{loadOptions(input.value.trim().length>=2?input.value.trim():'');});
      input.addEventListener('input',()=>{
        if(input.dataset.rel==='contacts' && /^0[\d-]*$/.test(input.value.trim()))applyPhoneMask(input);
        target.value='';syncClear();clearTimeout(t);const q=input.value.trim();
        t=setTimeout(()=>loadOptions(q),220);
      });
      input.addEventListener('blur',()=>setTimeout(()=>results.classList.add('hidden'),220));
    });
  }
  async function openForm(module,id=null,prefill={}){
    const schema=state.modules[module];if(!roleAllows(module,true)||schema.readonly)return;
    try{
      const record=id?(await api('record',{module,id})).record:{...prefill};
      const today=fmtIsoDate(new Date());
      if(!id){
        if(module==='contacts')record.type??='donor';
        if(module==='categories')record.active??='1';
        if(module==='campaigns'){record.start_date??=today;record.status??='active';}
        if(module==='receivers'){record.kind??='callcenter';record.active??='1';}
        if(module==='donations'){record.donated_at??=today;record.distribution_period??='once';record.hadeeya_status??='contacting';}
        if(module==='hadeeya'){record.unit??='ชิ้น';record.active??='1';}
        if(module==='stock_lots')record.quantity??=1;
        if(module==='delivery_companies')record.active??='1';
        if(module==='shipments'){
          record.quantity??=1;record.status??='preparing';
          if(record.donation_id){
            await optionNames('donations').catch(()=>({}));
            const donOpt=state.optionItems.donations?.[record.donation_id];
            if(donOpt){
              if(!record.note && donOpt.shipping_note)record.note=donOpt.shipping_note;
              if(!record.hadeeya_id && donOpt.hadeeya_id){
                record.hadeeya_id=donOpt.hadeeya_id;
                record.quantity=donOpt.hadeeya_qty||record.quantity||1;
              }
            }
            if(record.hadeeya_id && !record.lot_id){
              await optionNames('stock_lots').catch(()=>({}));
              const fifoLot=Object.values(state.optionItems.stock_lots||{}).find(l=>l.hadeeya_id===record.hadeeya_id && Number(l.quantity||0)>0);
              if(fifoLot)record.lot_id=fifoLot.id;
            }
          }
        }
        if(module==='tasks'){record.assigned_to??=state.user?.id||'';record.due_date??=today;record.priority??='normal';record.status??='open';}
        if(module==='feedback'){record.category??='suggestion';record.channel??='phone';record.status??='new';}
        if(module==='announcements')record.status??='published';
      }
      const fields=await Promise.all(Object.entries(schema.fields).map(([k,v])=>fieldHTML(k,v,record[k]??'',!!id,module,id||'',record)));
      const shipmentStockNote=module==='shipments'?`<div class="secondary-note" style="margin-top:16px"><strong>📦 ระบบอัตโนมัติสำหรับการจัดส่ง:</strong> เลือกฮาดียะห์แล้วระบบจะเลือกล็อตสต็อกที่มีของ (FIFO) ให้อัตโนมัติ · เลือกรายการบริจาคแล้วดึงที่อยู่ผู้รับให้อัตโนมัติ · พิมพ์เลขพัสดุแล้วปรับสถานะเป็น <em>จัดส่งแล้ว</em> พร้อมลงวันที่ส่งให้อัตโนมัติ</div>`:'';
      modal((id?'แก้ไข':'เพิ่ม')+' '+schema.label,`<form id="record-form"><div class="form-grid">${fields.join('')}</div>${shipmentStockNote}<div class="form-actions">${id&&canDeleteModule(module)?`<button type="button" class="btn danger" id="delete-record">ลบข้อมูล</button>`:''}<button type="button" class="btn" id="cancel-modal">ยกเลิก</button><button type="submit" class="btn primary">บันทึกข้อมูล</button></div></form>`);
      $('#cancel-modal').onclick=closeModal;
      const formEl=$('#record-form');
      wireRelationSearch(formEl);
      wireMultiHadeeyaWidgets(formEl);
      if(module==='contacts'){
        const addrEl=$('#f_address',formEl);
        const provEl=$('#f_province',formEl);
        const phoneEl=$('#f_phone',formEl);
        addrEl?.addEventListener('input',()=>{
          const detected=detectThaiProvince(addrEl.value);
          if(detected && provEl && !provEl.value.trim())provEl.value=detected;
        });
        let phoneWarn=$('#dup-phone-warn',formEl);
        if(phoneEl && !phoneWarn){
          phoneWarn=document.createElement('div');
          phoneWarn.id='dup-phone-warn';
          phoneWarn.className='secondary-note hidden';
          phoneWarn.style.marginTop='6px';
          phoneEl.parentElement.appendChild(phoneWarn);
        }
        let pTimer;
        phoneEl?.addEventListener('blur',()=>{phoneEl.value=formatThaiPhone(phoneEl.value);});
        phoneEl?.addEventListener('input',()=>{
          clearTimeout(pTimer);
          applyPhoneMask(phoneEl);
          const digits=phoneEl.value.replace(/\D+/g,'');
          if(digits.length<9){phoneWarn?.classList.add('hidden');return;}
          pTimer=setTimeout(async()=>{
            try{
              const r=await api('module',{module:'contacts',q:phoneEl.value,limit:5});
              const dup=(r.items||[]).find(c=>c.id!==id && String(c.phone||'').replace(/\D+/g,'')===digits);
              if(dup && phoneWarn){
                phoneWarn.innerHTML=`⚠️ เบอร์โทรนี้ตรงกับสมาชิกที่มีอยู่แล้ว: <strong>${esc(dup.name)}</strong> <button type="button" class="btn small" style="margin-left:8px" id="open-dup-contact">♙ เปิดดูโปรไฟล์</button>`;
                phoneWarn.classList.remove('hidden');
                $('#open-dup-contact',phoneWarn)?.addEventListener('click',()=>viewContactProfile(dup.id));
              } else phoneWarn?.classList.add('hidden');
            }catch(e){}
          },300);
        });
      }
      if(module==='shipments'){
        const trackEl=$('#f_tracking_no',formEl);
        const statusEl=$('#f_status',formEl);
        const sentEl=$('#f_sent_at',formEl);
        trackEl?.addEventListener('input',()=>{
          if(trackEl.value.trim()!==''){
            if(statusEl && statusEl.value==='preparing')statusEl.value='shipped';
            if(sentEl && !sentEl.value)sentEl.value=today;
          }
        });
      }
      formEl.onsubmit=async e=>{
        e.preventDefault();
        const data=formData(e.target);
        if(id)data.version=record.version;
        const submitBtn=formEl.querySelector('button[type="submit"]');
        try{
          const inlineConBox=formEl.querySelector('.inline-contact-box');
          if(inlineConBox && !data.contact_id){
            const cName=inlineConBox.querySelector('#quick-con-name')?.value.trim()||'';
            const cPhone=inlineConBox.querySelector('#quick-con-phone')?.value.trim()||'';
            const cAddr=inlineConBox.querySelector('#quick-con-address')?.value.trim()||'';
            const cProv=inlineConBox.querySelector('#quick-con-province')?.value.trim()||'';
            if(!cName){toast('กรุณาระบุชื่อผู้บริจาค',true);inlineConBox.querySelector('#quick-con-name')?.focus();return;}
            if(!cPhone||cPhone.replace(/\D+/g,'').length<9){toast('กรุณาระบุเบอร์โทรศัพท์อย่างน้อย 9-10 หลัก',true);inlineConBox.querySelector('#quick-con-phone')?.focus();return;}
            if(submitBtn)submitBtn.disabled=true;
            const conRes=await api('module',{module:'contacts'},'POST',{
              name:cName,
              phone:cPhone,
              address:cAddr,
              province:cProv||detectThaiProvince(cAddr)||'',
              type:'donor'
            });
            const newCon=conRes.record;
            state.options.contacts=state.options.contacts||{};
            state.options.contacts[newCon.id]=newCon.name;
            state.optionItems.contacts=state.optionItems.contacts||{};
            state.optionItems.contacts[newCon.id]=newCon;
            data.contact_id=newCon.id;
            const conTarget=formEl.querySelector('#f_contact_id');
            if(conTarget)conTarget.value=newCon.id;
            const conSearch=conTarget?.closest('.relation-picker')?.querySelector('.relation-search');
            if(conSearch)conSearch.value=newCon.name+(newCon.phone?' ('+newCon.phone+')':'');
            inlineConBox.remove();
            conTarget?.closest('.form-field')?.classList.remove('hidden');
          }
          if(submitBtn)submitBtn.disabled=true;
          await api(id?'record':'module',id?{module,id}:{module},id?'PUT':'POST',data);
          delete state.options[module];delete state.optionItems[module];
          if(module==='shipments'){delete state.options.stock_lots;delete state.optionItems.stock_lots;}
          if(module==='donations'){delete state.options.tasks;delete state.optionItems.tasks;}
          closeModal();toast(module==='donations'&&!id?'บันทึกข้อมูลและส่งต่อ Call Center อัตโนมัติเรียบร้อย':'บันทึกข้อมูลเรียบร้อย');render();
        }catch(error){
          if(submitBtn)submitBtn.disabled=false;
          toast(error.message,true);
        }
      };
      $('#delete-record')?.addEventListener('click',async()=>{if(!confirm('ยืนยันการลบรายการนี้? ระบบจะเก็บประวัติเพื่อการตรวจสอบ'))return;
        try{await api('record',{module,id},'DELETE',{version:record.version});closeModal();toast('ลบข้อมูลแล้ว');render();}catch(e){toast(e.message,true);}});
    }catch(e){toast(e.message,true);}
  }
  async function viewContactProfile(id){
    try{
      const p=await api('contact-profile',{id});
      const c=p.record,s=p.stats;
      const typeLabels={donor:'ผู้บริจาค',member:'สมาชิก',organization:'องค์กร'};
      const initials=(c.name||'ผ').trim().slice(0,1).toUpperCase();
      const canDonate=roleAllows('donations',true);
      const canTask=roleAllows('tasks',true);
      const canShip=roleAllows('shipments',true);
      const canEdit=roleAllows('contacts',true);
      const html=`
        <div class="donor-hero">
          <div class="donor-hero-left">
            <div class="donor-hero-avatar">${esc(initials)}</div>
            <div>
              <div class="donor-hero-title">
                <h3>${esc(c.name)}</h3>
                <span class="pill green">${esc(typeLabels[c.type]||c.type||'ผู้บริจาค')}</span>
                ${c.tags?c.tags.split(',').filter(Boolean).map(t=>`<span class="pill">${esc(t.trim())}</span>`).join(''):''}
              </div>
              <div class="donor-hero-meta">
                <span>☎ ${esc(c.phone||'ไม่ระบุเบอร์โทร')}</span>
                ${c.email?`<span>✉ ${esc(c.email)}</span>`:''}
                ${c.province?`<span>📍 ${esc(c.province)}</span>`:''}
                <span>รหัส: <code>${esc(c.id.slice(0,12))}</code></span>
              </div>
            </div>
          </div>
          <div class="donor-hero-actions">
            ${canDonate?`<button type="button" class="btn small primary" id="prof-add-donation">＋ เพิ่มรายการบริจาค</button>`:''}
            ${canTask?`<button type="button" class="btn small" id="prof-add-task">＋ งานติดตาม</button>`:''}
            ${canEdit?`<button type="button" class="btn small" id="prof-edit-contact">✎ แก้ไขข้อมูล</button>`:''}
          </div>
        </div>
        <div class="donor-kpi-grid">
          <div class="donor-kpi-card highlight">
            <div class="donor-kpi-label">ยอดบริจาคสะสม (Lifetime Value)</div>
            <div class="donor-kpi-val">${money(s.confirmed_satang)}</div>
            <div class="donor-kpi-sub">รวมทั้งหมด ${num(s.total_donations)} รายการ</div>
          </div>
          <div class="donor-kpi-card">
            <div class="donor-kpi-label">วันที่บริจาคล่าสุด</div>
            <div class="donor-kpi-val">${esc(s.last_donated_at?dateDisplay(s.last_donated_at):'ยังไม่เคย')}</div>
            <div class="donor-kpi-sub">รวมทั้งหมด ${num(s.total_donations)} รายการ</div>
          </div>
          <div class="donor-kpi-card">
            <div class="donor-kpi-label">ฮาดียะห์ / การจัดส่ง</div>
            <div class="donor-kpi-val">${num(s.total_shipments)} <small style="font-size:13px;font-weight:600">ครั้ง</small></div>
            <div class="donor-kpi-sub">รับสำเร็จแล้ว ${num(s.delivered_shipments)} รายการ</div>
          </div>
          <div class="donor-kpi-card">
            <div class="donor-kpi-label">งานติดตาม Call Center</div>
            <div class="donor-kpi-val">${num(s.open_tasks)} <small style="font-size:13px;font-weight:600">งานค้าง</small></div>
            <div class="donor-kpi-sub">ทั้งหมด ${num(s.total_tasks)} งาน · ข้อเสนอแนะ ${num(s.total_feedback)}</div>
          </div>
        </div>
        <div class="donor-tabs">
          <button type="button" class="donor-tab active" data-ptab="donations">♥ ประวัติการบริจาค <span class="donor-tab-count">${num(p.donations.length)}</span></button>
          <button type="button" class="donor-tab" data-ptab="shipments">▰ ฮาดียะห์ & การจัดส่ง <span class="donor-tab-count">${num(p.shipments.length)}</span></button>
          <button type="button" class="donor-tab" data-ptab="tasks">☷ งานติดตาม & ข้อเสนอแนะ <span class="donor-tab-count">${num(p.tasks.length+p.feedback.length)}</span></button>
          <button type="button" class="donor-tab" data-ptab="info">♙ ข้อมูลที่อยู่ & หมายเหตุ</button>
        </div>
        <div id="prof-pane-donations" class="donor-tab-pane">
          ${p.donations.length?`<div class="timeline-list">${p.donations.map(d=>`<div class="timeline-card">
            <div class="timeline-card-main">
              <div class="timeline-card-title">
                <span>${esc(d.campaign_name)}</span>
                ${d.hadeeya_status?humanValue('hadeeya_status',d.hadeeya_status,state.modules.donations?.fields?.hadeeya_status):''}
              </div>
              <div class="timeline-card-sub">
                <span>📅 วันที่บริจาค: ${esc(dateDisplay(d.donated_at||d.created_at))}</span>
                <span>ผู้รับแจ้ง: ${esc(d.receiver_name||'—')}</span>
              </div>
            </div>
            <div class="timeline-card-right">
              <strong style="font-size:16px">${money(d.amount_satang)}</strong>
              ${canShip?`<button type="button" class="btn small" data-ship-don="${esc(d.id)}" title="สร้างรายการจัดส่งฮาดียะห์สำหรับยอดบริจาคนี้">▰ จัดส่งฮาดียะห์</button>`:''}
              <button type="button" class="btn small ghost" data-view-don="${esc(d.id)}">เปิดดู</button>
            </div>
          </div>`).join('')}</div>`:`<div class="empty" style="padding:30px">ยังไม่มีประวัติการบริจาคสำหรับสมาชิกท่านนี้</div>`}
        </div>
        <div id="prof-pane-shipments" class="donor-tab-pane hidden">
          ${p.shipments.length?`<div class="timeline-list">${p.shipments.map(sh=>`<div class="timeline-card">
            <div class="timeline-card-main">
              <div class="timeline-card-title">
                <span>🎁 ${esc(sh.hadeeya_name)} (จำนวน ${num(sh.quantity||1)} ชิ้น)</span>
                ${humanValue('status',sh.status,state.modules.shipments?.fields?.status)}
              </div>
              <div class="timeline-card-sub">
                <span>ขนส่ง: ${esc(sh.courier_name||'—')}</span>
                <span>เลขพัสดุ: <strong>${esc(sh.tracking_no||'ยังไม่ระบุ')}</strong></span>
                <span>ล็อต: ${esc(sh.lot_code||'—')}</span>
                <span>วันที่ส่ง: ${esc(dateDisplay(sh.sent_at||sh.created_at))}</span>
              </div>
            </div>
            <div class="timeline-card-right" style="display:flex;gap:5px;align-items:center">
              <button type="button" class="btn small primary" data-print-shipment="${esc(sh.id)}" title="พิมพ์ใบปะหน้าพัสดุ" style="padding:2px 8px;font-size:11px">🖨 พิมพ์ป้าย</button>
              <button type="button" class="btn small ghost" data-view-ship="${esc(sh.id)}">เปิดดู</button>
            </div>
          </div>`).join('')}</div>`:`<div class="empty" style="padding:30px">ยังไม่มีประวัติการจัดส่งฮาดียะห์</div>`}
        </div>
        <div id="prof-pane-tasks" class="donor-tab-pane hidden">
          ${(p.tasks.length||p.feedback.length)?`<div class="timeline-list">
            ${p.tasks.map(tk=>`<div class="timeline-card">
              <div class="timeline-card-main">
                <div class="timeline-card-title"><span>☷ [งานติดตาม] ${esc(tk.title)}</span> ${humanValue('status',tk.status,state.modules.tasks?.fields?.status)}</div>
                <div class="timeline-card-sub"><span>กำหนดติดตาม: ${esc(dateDisplay(tk.due_date))}</span><span>ผู้รับผิดชอบ: ${esc(tk.assigned_name)}</span></div>
              </div>
              <div class="timeline-card-right"><button type="button" class="btn small ghost" data-view-task="${esc(tk.id)}">เปิดดู</button></div>
            </div>`).join('')}
            ${p.feedback.map(fb=>`<div class="timeline-card">
              <div class="timeline-card-main">
                <div class="timeline-card-title"><span>☏ [ข้อเสนอแนะ] ${esc(fb.topic)}</span> ${humanValue('status',fb.status,state.modules.feedback?.fields?.status)}</div>
                <div class="timeline-card-sub"><span>วันที่: ${esc(dateDisplay(fb.created_at))}</span></div>
              </div>
            </div>`).join('')}
          </div>`:`<div class="empty" style="padding:30px">ยังไม่มีงานติดตามหรือข้อเสนอแนะ</div>`}
        </div>
        <div id="prof-pane-info" class="donor-tab-pane hidden">
          <div class="detail-block"><div class="detail-label">ที่อยู่จัดส่ง</div><div class="detail-value">${esc(c.address||'—')}</div></div>
          <div class="detail-block"><div class="detail-label">จังหวัด</div><div class="detail-value">${esc(c.province||'—')}</div></div>
          <div class="detail-block"><div class="detail-label">บันทึกเพิ่มเติม</div><div class="detail-value">${esc(c.notes||'—')}</div></div>
          <div class="detail-block"><div class="detail-label">รหัสระบบเก่า (Legacy ID)</div><div class="detail-value">${esc(c.legacy_id||'—')}</div></div>
          <div class="detail-block"><div class="detail-label">วันที่สร้าง / อัปเดตล่าสุด</div><div class="detail-value">${esc(dateDisplay(c.created_at))} / ${esc(dateDisplay(c.updated_at))} (v${esc(c.version)})</div></div>
        </div>
      `;
      modal('โปรไฟล์ผู้บริจาค 360° • '+c.name, html, true);
      document.querySelectorAll('[data-ptab]').forEach(tab=>tab.addEventListener('click',()=>{
        document.querySelectorAll('[data-ptab]').forEach(t=>t.classList.toggle('active',t===tab));
        ['donations','shipments','tasks','info'].forEach(k=>$('#prof-pane-'+k)?.classList.toggle('hidden',k!==tab.dataset.ptab));
      }));
      $('#prof-add-donation')?.addEventListener('click',()=>openForm('donations',null,{contact_id:id}));
      $('#prof-add-task')?.addEventListener('click',()=>openForm('tasks',null,{contact_id:id}));
      $('#prof-edit-contact')?.addEventListener('click',()=>openForm('contacts',id));
      document.querySelectorAll('[data-ship-don]').forEach(b=>b.addEventListener('click',()=>openForm('shipments',null,{donation_id:b.dataset.shipDon})));
      document.querySelectorAll('[data-view-don]').forEach(b=>b.addEventListener('click',()=>viewRecord('donations',b.dataset.viewDon)));
      document.querySelectorAll('[data-view-ship]').forEach(b=>b.addEventListener('click',()=>viewRecord('shipments',b.dataset.viewShip)));
      document.querySelectorAll('[data-print-shipment]').forEach(b=>b.addEventListener('click',()=>openShippingLabels({id:b.dataset.printShipment})));
      document.querySelectorAll('[data-view-task]').forEach(b=>b.addEventListener('click',()=>viewRecord('tasks',b.dataset.viewTask)));
    }catch(e){toast(e.message,true);}
  }
  async function viewRecord(module,id){
    if(module==='contacts')return viewContactProfile(id);
    try{const r=(await api('record',{module,id})).record;const schema=state.modules[module];
      for(const f of Object.values(schema.fields))if(f.type==='relation'&&roleAllows(f.module))await optionNames(f.module).catch(()=>({}));
      let fields=Object.entries(schema.fields).map(([k,f])=>{
        if((module==='donations'||module==='shipments') && Array.isArray(r.hadeeya_items) && r.hadeeya_items.length>0){
          if(k==='hadeeya_qty')return '';
          if(k==='hadeeya_id'){
            const chips=r.hadeeya_items.map(it=>{
              const nm=state.options.hadeeya?.[it.hadeeya_id]||it.hadeeya_id;
              return `<span class="mh-detail-chip">🎁 ${esc(nm)} <strong>× ${num(it.qty||1)} ชิ้น</strong></span>`;
            }).join('');
            return `<div class="detail-block"><div class="detail-label">${esc(f.label)} (${num(r.hadeeya_items.length)} รายการ)</div><div class="detail-value"><div class="mh-detail-list">${chips}</div></div></div>`;
          }
        }
        return `<div class="detail-block"><div class="detail-label">${esc(f.label)}</div><div class="detail-value">${humanValue(k,r[k],f,r,module)}</div></div>`;
      }).join('');
      if(module==='shipments' && r.lot_id){
        const stBadge=r.stock_deducted?`<span class="pill green">✓ ตัดสต็อกจากล็อตอัตโนมัติแล้ว (${num(r.deducted_qty||r.quantity||1)} ชิ้น)</span>`:`<span class="pill yellow">↺ คืนสต็อกแล้ว / ยังไม่ตัดสต็อก</span>`;
        fields+=`<div class="detail-block"><div class="detail-label">สถานะการตัดสต็อกคลังสินค้า</div><div class="detail-value">${stBadge}</div></div>`;
      }
      modal('รายละเอียด • '+schema.label,fields+`<div class="detail-block"><div class="detail-label">รหัสระบบ / เวอร์ชัน</div><div class="detail-value">${esc(r.id)} / v${esc(r.version)}</div></div><div class="form-actions">${module==='contacts'?btn('♙ โปรไฟล์ 360°','profile',''):''}${module==='donations'&&roleAllows('shipments',true)?btn('▰ สร้างรายการจัดส่งฮาดียะห์','create-shipment','primary'):''}${module==='shipments'?btn('🖨 พิมพ์ใบปะหน้าพัสดุ','print-label','primary'):''}${module==='shipments'&&(r.tracking_no||['shipped','delivered'].includes(r.status))?btn('💬 แจ้งพัสดุผู้บริจาค','notify-donor',''):''}${module==='stock_lots'&&roleAllows('inventory_moves',true)?btn('⇄ ปรับสต็อก','movement','primary'):''}${['shipments','campaigns'].includes(module)&&roleAllows(module,true)?btn('⇧ แนบหลักฐาน / ภาพ','upload',''):''}${roleAllows(module,true)&&!schema.readonly?btn('แก้ไขรายการ','edit',''):''}</div>`);
      $('[data-action="edit"]')?.addEventListener('click',()=>openForm(module,id));
      $('[data-action="movement"]')?.addEventListener('click',()=>openMovement(id));
      $('[data-action="upload"]')?.addEventListener('click',()=>openUpload(module,id));
      $('[data-action="create-shipment"]')?.addEventListener('click',()=>openForm('shipments',null,{donation_id:id}));
      $('[data-action="print-label"]')?.addEventListener('click',()=>openShippingLabels({id}));
      $('[data-action="notify-donor"]')?.addEventListener('click',()=>openTrackingNotifyModal(id));
    }catch(e){toast(e.message,true);}
  }
  async function openShippingLabels(opts={}){
    try{
      toast('กำลังเตรียมข้อมูลใบปะหน้าพัสดุ…');
      const params={};
      if(opts.id)params.id=opts.id;
      else if(opts.ids)params.ids=Array.isArray(opts.ids)?opts.ids.join(','):opts.ids;
      else if(opts.preparing)params.preparing=1;
      const data=await api('shipping-labels',params);
      if(!data.labels||data.labels.length===0){
        toast('ไม่พบรายการที่พร้อมพิมพ์ใบปะหน้า',true);
        return;
      }
      const sender=data.sender||{};
      const labels=data.labels;
      const today=fmtIsoDate(new Date());

      const wcLogoSvg=`<svg viewBox="0 0 256 256" width="34" height="34" xmlns="http://www.w3.org/2000/svg"><rect width="256" height="256" rx="62" fill="#172a42"/><path d="M46 77l30 103h28l24-60 24 60h28l30-103h-31l-17 65-22-65h-24l-22 65-17-65z" fill="white"/><circle cx="210" cy="184" r="15" fill="#a2bb3b"/></svg>`;

      function cleanShippingNote(note){
        if(!note || !note.trim()) return '';
        const lines=note.split(/[|\n]/).map(s=>s.trim()).filter(Boolean);
        const filtered=lines.filter(line=>{
          if(/^ผู้รับ\s*[:：]/i.test(line)) return false;
          if(/^โทร\s*[:：]/i.test(line)) return false;
          if(/^ที่อยู่\s*[:：]/i.test(line)) return false;
          return true;
        });
        return filtered.join(' · ').trim();
      }

      function formatShippingRecipientAddress(rawAddress, fallbackProvince=''){
        if(!rawAddress || !rawAddress.trim()) return '<div class="ship-addr-base muted">— ไม่ระบุที่อยู่จัดส่ง —</div>';
        let addr=rawAddress.trim();
        let zipcode='';
        const zipMatch=addr.match(/\b(\d{5})\b/);
        if(zipMatch){
          zipcode=zipMatch[1];
          addr=addr.replace(zipMatch[0],'').trim();
        }
        let province=fallbackProvince||'';
        const provMatch=addr.match(/(?:จังหวัด|จ\.)\s*([^\s]+)/u) || addr.match(/(กรุงเทพมหานคร|กรุงเทพฯ|กทม\.?)/u);
        if(provMatch){
          province=(provMatch[1]==='กรุงเทพฯ'||provMatch[1]==='กทม.'||provMatch[1]==='กทม')?'กรุงเทพมหานคร':(provMatch[1].startsWith('จ')?provMatch[1]:(provMatch[2]||provMatch[1]));
        }
        let district='';
        const distMatch=addr.match(/(อำเภอ|อ\.|เขต)\s*([^\s,]+)/u);
        if(distMatch){
          district=`${distMatch[1]} ${distMatch[2]}`;
        }
        let subdistrict='';
        const subMatch=addr.match(/(ตำบล|ต\.|แขวง)\s*([^\s,]+)/u);
        if(subMatch){
          subdistrict=`${subMatch[1]} ${subMatch[2]}`;
        }

        let cutIndex=addr.length;
        for(const prefix of [subdistrict, district, 'จังหวัด', 'จ.', 'กรุงเทพ']){
          if(prefix){
            const kw=prefix.split(' ')[0];
            const pos=addr.indexOf(kw);
            if(pos>0 && pos<cutIndex) cutIndex=pos;
          }
        }
        const baseStreet=addr.substring(0,cutIndex).trim().replace(/[,]+$/,'');
        const zipBoxes=zipcode?`<div class="ship-zipcode-boxes" title="รหัสไปรษณีย์ ${esc(zipcode)}">${zipcode.split('').map(d=>`<span class="ship-zip-digit">${esc(d)}</span>`).join('')}</div>`:'';

        let html='<div class="ship-address-structured">';
        if(baseStreet && (subdistrict || district || province)){
          html+=`<div class="ship-addr-base">${esc(baseStreet)}</div>`;
          if(subdistrict || district){
            html+=`<div class="ship-addr-subdist">
              ${subdistrict?`<span>${esc(subdistrict)}</span>`:''}
              ${district?`<span>${esc(district)}</span>`:''}
            </div>`;
          }
          html+=`<div class="ship-addr-province">
            <span class="ship-prov-tag">จ. ${esc(province||'—')}</span>
            ${zipBoxes}
          </div>`;
        } else {
          html+=`<div class="ship-addr-base">${esc(rawAddress)}</div>`;
          if(province && !rawAddress.includes(province)){
            html+=`<div class="ship-addr-province"><span class="ship-prov-tag">จ. ${esc(province)}</span> ${zipBoxes}</div>`;
          } else if(zipBoxes){
            html+=`<div class="ship-addr-province">${zipBoxes}</div>`;
          }
        }
        html+='</div>';
        return html;
      }

      const modalHtml=`
        <div id="shipping-label-modal" class="label-modal-backdrop">
          <div class="label-modal-box">
            <div class="label-modal-head">
              <div class="label-modal-title">
                <span>🖨 พิมพ์ใบปะหน้าพัสดุฮาดียะห์ (Shipping Labels)</span>
                <span class="pill green">${num(labels.length)} รายการ</span>
              </div>
              <div class="label-modal-actions">
                <div class="label-paper-switch" title="เลือกขนาดกระดาษสำหรับพิมพ์">
                  <button type="button" class="label-paper-btn active" data-paper="a6">🏷 A6 (105×148 มม. / สติกเกอร์แปะกล่อง)</button>
                  <button type="button" class="label-paper-btn" data-paper="a5">📄 A5 (148×210 มม. / ครึ่ง A4)</button>
                  <button type="button" class="label-paper-btn" data-paper="a4">📑 A4 (4 ป้าย/แผ่น)</button>
                </div>
                <button type="button" class="btn primary btn-label-action" id="do-print-labels">🖨 สั่งพิมพ์ (Print)</button>
                <button type="button" class="btn btn-label-action" id="do-pdf-labels" title="พิมพ์เป็นไฟล์ PDF ผ่านหน้าต่างเบราว์เซอร์">📥 บันทึก PDF</button>
                <button type="button" class="btn" id="close-label-modal">✕ ปิด</button>
              </div>
            </div>
            <div class="label-notice-bar">
              <div>💡 <strong>คำแนะนำการพิมพ์:</strong> รองรับเครื่องพิมพ์ความร้อน (A6) และเครื่องพิมพ์ทั่วไป (A5, A4) · ในหน้าต่างพิมพ์แนะนำตั้งค่า Margins เป็น <em>"None (ไม่มีขอบ)"</em> เพื่อสัดส่วนที่พอดีที่สุด</div>
              <div class="muted">วันที่: ${esc(today)}</div>
            </div>
            <div class="label-preview-stage">
              <div id="print-labels-container" class="paper-a6">
                ${labels.map(lbl=>{
                  const cleanNote=cleanShippingNote(lbl.note);
                  const formattedPhone=formatThaiPhone(lbl.recipient.phone||'');
                  const addrHtml=formatShippingRecipientAddress(lbl.recipient.address, lbl.recipient.province);
                  const barcodeText=lbl.tracking_no || lbl.barcode_text || '';
                  return `
                    <div class="ship-label">
                      <!-- Header: Brand & Courier -->
                      <div class="ship-label-head">
                        <div class="ship-brand-group">
                          <div class="ship-brand-logo">${wcLogoSvg}</div>
                          <div class="ship-brand-text">
                            <span class="ship-brand-title">WHITE CHANNEL</span>
                            <span class="ship-brand-sub">ใบนำส่งพัสดุของที่ระลึก (ฮาดียะห์)</span>
                            <span class="ship-brand-org">มูลนิธิศรัทธาชนเพื่อการศึกษาและเด็กกำพร้า</span>
                          </div>
                        </div>
                        <div class="ship-head-meta">
                          <span class="ship-courier-tag">🚚 ${esc(lbl.courier_name||'พัสดุด่วน')}</span>
                        </div>
                      </div>

                      <!-- Sender & Internal Reference Bar -->
                      <div class="ship-sender-bar">
                        <div class="ship-sender-info">
                          <div class="ship-sender-label">ผู้ส่ง (FROM / SENDER)</div>
                          <div class="ship-sender-name">${esc(sender.name||'สถานีโทรทัศน์ไวท์แชนแนล (White Channel)')}</div>
                          <div class="ship-sender-detail">${esc(sender.address||'58 ซ.รามคำแหง 60 แยก 7 แขวงหัวหมาก เขตบางกะปิ กทม. 10240')} · โทร. ${esc(sender.phone||'02-103-6000')}</div>
                        </div>
                        <div class="ship-ref-info">
                          <div class="ship-ref-title">เลขอ้างอิงบริจาค</div>
                          <div class="ship-ref-code">${esc(lbl.donation_barcode||lbl.shipment_id.slice(0,12))}</div>
                        </div>
                      </div>

                      <!-- Recipient Card (High Prominence) -->
                      <div class="ship-recipient-card">
                        <div class="ship-to-header">
                          <span class="ship-to-badge">📍 ผู้รับพัสดุ (TO / RECIPIENT)</span>
                          <span class="ship-to-subtag">✓ ตรวจสอบผู้รับแล้ว</span>
                        </div>
                        <div class="ship-to-name">${esc(lbl.recipient.name||'ผู้บริจาค (ไม่ระบุนาม)')}</div>
                        <div class="ship-to-phone-row">
                          <div class="ship-phone-badge" title="เบอร์โทรผู้รับสำหรับเจ้าหน้าที่ขนส่ง">
                            <span class="phone-icon">📞</span>
                            <span class="phone-digits">${esc(formattedPhone || '—')}</span>
                          </div>
                        </div>
                        ${addrHtml}
                      </div>

                      <!-- Packing Checklist (Warehouse & Picking) -->
                      <div class="ship-checklist-card">
                        <div class="ship-checklist-title">
                          <span>📦 รายการของที่ระลึกที่ต้องบรรจุ (Packing Checklist)</span>
                        </div>
                        <table class="ship-checklist-table">
                          <thead>
                            <tr>
                              <th class="ship-th-item">รายการของที่ระลึก</th>
                              <th class="ship-th-lot">รหัส LOT</th>
                              <th class="ship-th-loc">ที่เก็บ</th>
                              <th class="ship-th-qty">จำนวน</th>
                            </tr>
                          </thead>
                          <tbody>
                            <tr>
                              <td class="ship-td-item">
                                <div class="ship-item-name">${esc(lbl.item.name)}</div>
                                ${lbl.item.sku?`<div class="ship-item-sku">SKU: ${esc(lbl.item.sku)}</div>`:''}
                              </td>
                              <td class="ship-td-lot"><span class="ship-lot-badge">${esc(lbl.item.lot_code||'—')}</span></td>
                              <td class="ship-td-loc"><span class="ship-loc-badge">${esc(lbl.item.location||'คลังหลัก')}</span></td>
                              <td class="ship-td-qty"><span class="ship-qty-badge">${num(lbl.item.quantity)} ${esc(lbl.item.unit)}</span></td>
                            </tr>
                          </tbody>
                        </table>
                      </div>

                      <!-- Delivery Note (Only genuine notes, no duplicate recipient) -->
                      ${cleanNote?`
                        <div class="ship-custom-note">
                          <strong>📌 หมายเหตุจัดส่ง:</strong> ${esc(cleanNote)}
                        </div>
                      `:''}

                      <!-- Barcode & Tracking Section -->
                      <div class="ship-barcode-card">
                        <div class="ship-barcode-wrap">
                          ${lbl.barcode_svg||''}
                        </div>
                        <div class="ship-tracking-title">
                          ${lbl.tracking_no?`TRACKING NO: ${esc(lbl.tracking_no)}`:`REF: ${esc(barcodeText)}`}
                        </div>
                        <div class="ship-tracking-refs">
                          <span>รหัสจัดส่ง: <code>${esc(lbl.shipment_id)}</code></span>
                          ${lbl.donation_barcode?`<span>อ้างอิง: <code>${esc(lbl.donation_barcode)}</code></span>`:''}
                        </div>
                      </div>
                    </div>
                  `;
                }).join('')}
              </div>
            </div>
          </div>
        </div>
      `;
      $('#shipping-label-modal')?.remove();
      document.body.insertAdjacentHTML('beforeend',modalHtml);
      const modalEl=$('#shipping-label-modal');
      const containerEl=$('#print-labels-container');
      modalEl.querySelectorAll('[data-paper]').forEach(b=>{
        b.onclick=()=>{
          modalEl.querySelectorAll('[data-paper]').forEach(x=>x.classList.remove('active'));
          b.classList.add('active');
          const paper=b.dataset.paper;
          containerEl.className='paper-'+paper;
        };
      });

      const executePrint=()=>{
        const oldTitle=document.title;
        document.title=`Shipping_Labels_WhiteChannel_${today}`;
        window.print();
        setTimeout(()=>{document.title=oldTitle;},1000);
      };

      $('#do-print-labels').onclick=executePrint;
      $('#do-pdf-labels').onclick=()=>{
        toast('เลือก "Save as PDF" หรือ "บันทึกเป็น PDF" ในหน้าต่างพิมพ์');
        executePrint();
      };

      const closePrintModal=()=>{modalEl.remove();document.removeEventListener('keydown',handleEsc);};
      const handleEsc=e=>{if(e.key==='Escape')closePrintModal();};
      $('#close-label-modal').onclick=closePrintModal;
      modalEl.onclick=e=>{if(e.target===modalEl)closePrintModal();};
      document.addEventListener('keydown',handleEsc);
    }catch(e){toast(e.message||'ไม่สามารถโหลดใบปะหน้าพัสดุได้',true);}
  }
  async function openQuickDispatchModal(shipmentId){
    try{
      const r=(await api('record',{module:'shipments',id:shipmentId})).record;
      await optionNames('delivery_companies').catch(()=>({}));
      await optionNames('hadeeya').catch(()=>({}));
      const couriers=state.options.delivery_companies||{};
      const today=fmtIsoDate(new Date());
      const hadeeyaName=state.options.hadeeya?.[r.hadeeya_id]||r.hadeeya_id||'ฮาดียะห์';

      const modalHtml=`
        <form id="quick-dispatch-form" class="stack" style="display:grid;gap:16px">
          <div style="background:var(--card-sub);padding:13px 15px;border-radius:11px;border:1px solid var(--line);font-size:12.5px;line-height:1.55">
            <div><strong>รายการจัดส่ง:</strong> <span class="muted">${esc(r.id)}</span></div>
            <div><strong>ของที่ระลึก:</strong> <strong>${esc(hadeeyaName)}</strong> (จำนวน ${num(r.quantity||1)} ชิ้น)</div>
          </div>

          <label class="form-field">
            <span class="field-title">หมายเลขพัสดุ (Tracking No.)</span>
            <input type="text" name="tracking_no" id="dispatch-tracking-input" value="${esc(r.tracking_no||'')}" placeholder="เช่น EF123456789TH หรือยิงบาร์โค้ดจากม้วนสติกเกอร์ขนส่ง…" autofocus>
          </label>

          <div class="form-grid">
            <label class="form-field">
              <span class="field-title">บริษัทขนส่ง</span>
              <select name="delivery_company_id">
                <option value="">— เลือกขนส่ง (ถ้ามี) —</option>
                ${Object.entries(couriers).map(([cid,cname])=>`<option value="${esc(cid)}" ${r.delivery_company_id===cid?'selected':''}>${esc(cname)}</option>`).join('')}
              </select>
            </label>

            <label class="form-field">
              <span class="field-title">วันที่ส่งพัสดุ</span>
              <input type="date" name="sent_at" value="${esc(r.sent_at||today)}">
            </label>
          </div>

          <p class="secondary-note" style="margin:0">📦 เมื่อบันทึก ระบบจะปรับสถานะเป็น <strong>"จัดส่งแล้ว"</strong> และตัดสต็อกจากล็อตให้อัตโนมัติ</p>

          <div class="form-actions" style="margin-top:14px;padding-top:14px">
            <button type="button" class="btn" id="cancel-modal">ยกเลิก</button>
            <button type="submit" class="btn primary" style="font-weight:800;gap:6px">🚚 บันทึกการจัดส่ง</button>
          </div>
        </form>
      `;

      modal('🚚 บันทึกการจัดส่งพัสดุ', modalHtml);
      $('#cancel-modal').onclick=closeModal;
      setTimeout(()=>$('#dispatch-tracking-input')?.focus(),120);

      $('#quick-dispatch-form').onsubmit=async e=>{
        e.preventDefault();
        const fd=new FormData(e.target);
        const trackingNo=(fd.get('tracking_no')||'').trim();
        const courierId=fd.get('delivery_company_id')||'';
        const sentAt=fd.get('sent_at')||today;
        try{
          await api('quick-status',{},'POST',{
            module:'shipments',
            id:shipmentId,
            field:'status',
            value:'shipped',
            tracking_no:trackingNo,
            delivery_company_id:courierId,
            sent_at:sentAt
          });
          delete state.options.stock_lots;
          closeModal();
          toast('บันทึกการจัดส่งเรียบร้อยแล้ว');
          render();
          if(trackingNo){
            setTimeout(()=>openTrackingNotifyModal(shipmentId), 180);
          }
        }catch(err){
          toast(err.message,true);
        }
      };
    }catch(err){
      toast(err.message,true);
    }
  }
  async function confirmReturnShipment(shipmentId){
    if(!confirm('ยืนยันบันทึกเป็น "พัสดุตีกลับ" หรือไม่?\n\n• ระบบจะปรับสถานะเป็น ตีกลับ (คืนสต็อก)\n• นำของที่ระลึกคืนเข้าสต็อกในคลังให้อัตโนมัติ\n• สร้างงานติดตามให้ Call Center โทรตรวจสอบที่อยู่ใหม่'))return;
    try{
      await api('quick-status',{},'POST',{module:'shipments',id:shipmentId,field:'status',value:'returned'});
      delete state.options.stock_lots;
      toast('บันทึกพัสดุตีกลับและคืนสต็อกเรียบร้อย');
      render();
    }catch(err){
      toast(err.message,true);
    }
  }
  async function openTrackingNotifyModal(shipmentId){
    try{
      toast('กำลังดึงข้อมูลพัสดุและจัดเตรียมข้อความ…');
      const data=await api('shipping-labels',{id:shipmentId});
      const lbl=data.labels?.[0];
      if(!lbl)throw new Error('ไม่พบข้อมูลรายการจัดส่งนี้');

      const recipName=lbl.recipient?.name||'ผู้มีจิตศรัทธา';
      const recipPhone=lbl.recipient?.phone||'';
      const cleanPhone=recipPhone.replace(/\D/g,'');
      const itemName=lbl.item?.name||'ของที่ระลึก ฮาดียะห์ White Channel';
      const itemQty=lbl.item?.quantity||1;
      const itemUnit=lbl.item?.unit||'ชิ้น';
      const courierName=lbl.courier_name||'ขนส่งพัสดุด่วน';
      const trackingNo=lbl.tracking_no||'—';
      const trackingUrl=lbl.tracking_url||(trackingNo!=='—'?`https://www.google.com/search?q=${encodeURIComponent(trackingNo)}`:'');

      let defaultMsg=`เรียน คุณ${recipName}\n`;
      defaultMsg+=`มูลนิธิศรัทธาชนเพื่อการศึกษาและเด็กกำพร้า (White Channel) ขอขอบพระคุณท่านเป็นอย่างยิ่งที่ได้ร่วมบริจาคสนับสนุน\n\n`;
      defaultMsg+=`ทางมูลนิธิฯ ได้จัดส่งของที่ระลึกฮาดียะห์ "${itemName}" (${itemQty} ${itemUnit}) ให้ท่านเรียบร้อยแล้วครับ\n\n`;
      defaultMsg+=`🚚 ขนส่ง: ${courierName}\n`;
      defaultMsg+=`📦 หมายเลขพัสดุ (Tracking No.): ${trackingNo}\n`;
      if(trackingUrl){
        defaultMsg+=`🔍 ตรวจสอบสถานะการจัดส่งได้ที่:\n${trackingUrl}\n`;
      }
      defaultMsg+=`\nขออัลลอฮฺทรงตอบแทนความดีงามและความจำเริญแด่ท่านและครอบครัวครับ (ญะซากุมุลลอฮุค็อยร็อน)`;

      const lineShareUrl=`https://line.me/R/msg/text/?${encodeURIComponent(defaultMsg)}`;
      const smsUrl=cleanPhone?`sms:${cleanPhone}?body=${encodeURIComponent(defaultMsg)}`:'';

      const modalHtml=`
        <div class="stack" style="display:grid;gap:14px">
          <div style="background:var(--card-sub);padding:14px 16px;border-radius:12px;border:1px solid var(--line);display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;font-size:12.5px">
            <div><span class="muted">ผู้รับ:</span> <strong>${esc(recipName)}</strong></div>
            <div><span class="muted">เบอร์โทร:</span> ${recipPhone?`<a href="tel:${esc(cleanPhone)}" style="color:var(--accent-text);font-weight:700">📞 ${esc(recipPhone)}</a>`:'—'}</div>
            <div><span class="muted">ขนส่ง:</span> <strong>${esc(courierName)}</strong></div>
            <div><span class="muted">เลขพัสดุ:</span> <strong style="font-family:monospace;font-size:13px">${esc(trackingNo)}</strong> ${trackingUrl?`<a href="${esc(trackingUrl)}" target="_blank" rel="noopener" class="pill green" style="padding:1px 6px;margin-left:4px;font-size:10px">↗ เช็กพัสดุ</a>`:''}</div>
          </div>

          <div>
            <label class="form-field" style="margin-top:0">
              <span class="field-title" style="display:flex;justify-content:space-between;align-items:center">
                <span>ข้อความแจ้งผู้บริจาค (สามารถแก้ไขเพิ่มเติมได้ก่อนกดก๊อปปี้)</span>
                <span class="muted" style="font-weight:normal;font-size:11px">พร้อมส่งใน LINE หรือ SMS ทันที</span>
              </span>
              <textarea id="notify-msg-text" rows="10" style="font-size:13px;line-height:1.6;font-family:inherit">${esc(defaultMsg)}</textarea>
            </label>
          </div>

          <div class="form-actions" style="display:flex;gap:10px;flex-wrap:wrap;justify-content:space-between;align-items:center;border-top:1px solid var(--line);padding-top:14px">
            <div style="display:flex;gap:8px;flex-wrap:wrap">
              <button type="button" class="btn primary" id="btn-copy-notify-msg" style="gap:6px">
                <span>📋 คัดลอกข้อความ (Copy)</span>
              </button>
              <a href="${esc(lineShareUrl)}" target="_blank" rel="noopener" class="btn" style="background:#06c755;color:#fff;border-color:#06c755;gap:6px" id="btn-line-share">
                <span>🟢 เปิดแชร์เข้า LINE</span>
              </a>
              ${cleanPhone?`<a href="${esc(smsUrl)}" class="btn" style="gap:6px" id="btn-sms-send"><span>📱 ส่ง SMS</span></a>`:''}
            </div>
            <button type="button" class="btn ghost" id="notify-modal-close">ปิด</button>
          </div>
        </div>
      `;

      modal('💬 ข้อความแจ้งเลขพัสดุผู้บริจาค (LINE / SMS)', modalHtml, true);
      $('#notify-modal-close')?.addEventListener('click', closeModal);

      const msgArea=$('#notify-msg-text');
      const lineBtn=$('#btn-line-share');
      const smsBtn=$('#btn-sms-send');
      msgArea?.addEventListener('input',()=>{
        const txt=msgArea.value;
        if(lineBtn)lineBtn.href=`https://line.me/R/msg/text/?${encodeURIComponent(txt)}`;
        if(smsBtn&&cleanPhone)smsBtn.href=`sms:${cleanPhone}?body=${encodeURIComponent(txt)}`;
      });

      $('#btn-copy-notify-msg')?.addEventListener('click', async ()=>{
        const txt=msgArea?.value||defaultMsg;
        try{
          if(navigator.clipboard && window.isSecureContext){
            await navigator.clipboard.writeText(txt);
          } else {
            const ta=document.createElement('textarea');
            ta.value=txt;
            document.body.appendChild(ta);
            ta.select();
            document.execCommand('copy');
            ta.remove();
          }
          toast('✓ คัดลอกข้อความเรียบร้อย นำไปวางใน LINE หรือแชทได้ทันที!');
        }catch(e){
          toast('คัดลอกไม่สำเร็จ โปรดลากแถบดำเพื่อคัดลอกด้วยตนเอง', true);
        }
      });
    }catch(err){
      toast(err.message,true);
    }
  }
  async function openBatchImportTrackingModal(){
    const couriers=state.optionItems?.delivery_companies||{};
    const courierOptions=Object.values(couriers).map(c=>`<option value="${esc(c.id)}">${esc(c.name)}</option>`).join('');
    const today=new Date().toISOString().slice(0,10);

    const parseTrackingInput=(raw)=>{
      const lines=raw.split(/\r?\n/).map(l=>l.trim()).filter(Boolean);
      const items=[];
      const isTracking=t=>/^(TH\d|[A-Z]{2}\d{9}[A-Z]{2}|JT\w+|KEX\w+|KER\w+|SHP\w+|SPX\w+|\d{10,22})/i.test(t);

      const cleanMatchKey=(str)=>{
        const rcp=str.match(/RCP-[\w-]+/i);
        if(rcp)return rcp[0];
        const shp=str.match(/shp_[\w-]+/i);
        if(shp)return shp[0];
        const phone=str.match(/0[2-9][0-9-]{7,11}/);
        if(phone)return phone[0];
        return str.trim();
      };

      let pendingRef=null;
      let pendingTracking=null;

      for(let i=0;i<lines.length;i++){
        const line=lines[i];
        let parts=line.split(/[\t,;|]/).map(p=>p.trim()).filter(Boolean);
        if(parts.length<2)parts=line.split(/\s+/).map(p=>p.trim()).filter(Boolean);

        if(parts.length>=2){
          let tracking='';
          let match='';
          const trkIdx=parts.findIndex(isTracking);
          if(trkIdx!==-1){
            tracking=parts[trkIdx];
            const rest=parts.filter((_,idx)=>idx!==trkIdx);
            match=rest.join(' ');
          } else {
            match=parts.join(' ');
          }

          if(tracking && match){
            items.push({tracking_no:tracking,match:cleanMatchKey(match)});
            pendingRef=null;pendingTracking=null;
            continue;
          } else {
            if(pendingTracking){
              items.push({tracking_no:pendingTracking,match:cleanMatchKey(match)});
              pendingTracking=null;
              continue;
            } else {
              pendingRef=match;
              continue;
            }
          }
        }

        const single=parts[0]||line;
        if(isTracking(single)){
          if(pendingRef){
            items.push({tracking_no:single,match:cleanMatchKey(pendingRef)});
            pendingRef=null;
          } else {
            pendingTracking=single;
          }
        } else {
          if(pendingTracking){
            items.push({tracking_no:pendingTracking,match:cleanMatchKey(single)});
            pendingTracking=null;
          } else {
            pendingRef=single;
          }
        }
      }
      return items;
    };

    const modalHtml=`
      <div class="stack" style="display:grid;gap:14px">
        <div class="secondary-note" style="font-size:12px;line-height:1.6">
          <strong>💡 วิธีนำเข้าเลขพัสดุ (ยืดหยุ่นสูง วางได้ทันที):</strong>
          <br>• <strong>ในบรรทัดเดียวกัน:</strong> คั่นด้วยเคาะเว้นวรรค แท็บ หรือเครื่องหมายจุลภาค <code>,</code> เช่น:
          <br>&nbsp;&nbsp;<code>TH8899001122B  RCP-20261111-001</code> หรือ <code>TH8899001122B  081-234-5678</code>
          <br>• <strong>สลับหน้าหลังได้:</strong> <code>RCP-20261111-001  TH8899001122B</code> (ระบบแยกแยะเลขพัสดุและเลขอ้างอิงให้อัตโนมัติ)
          <br>• <strong>คนละบรรทัด:</strong> บรรทัดหนึ่งเป็นเลขอ้างอิง/เบอร์โทร และอีกบรรทัดเป็นเลขพัสดุ ระบบก็จับคู่ให้เองได้ครับ
        </div>

        <div class="form-grid">
          <label class="form-field">
            <span class="field-title">บริษัทขนส่ง</span>
            <select id="import-courier-select">
              <option value="">— เลือกบริษัทขนส่ง (ถ้ามี) —</option>
              ${courierOptions}
            </select>
          </label>
          <label class="form-field">
            <span class="field-title">วันที่จัดส่ง</span>
            <input type="date" id="import-sent-date" value="${today}">
          </label>
          <label class="form-field field-full">
            <span class="field-title">เลือกไฟล์ CSV หรือ TXT (หรือวางข้อความด้านล่างโดยตรง)</span>
            <input type="file" id="import-file-input" accept=".csv,.txt">
          </label>
          <label class="form-field field-full">
            <span class="field-title">กล่องข้อความข้อมูลพัสดุ (คัดลอกจาก Excel มาวางได้เลย) <span class="req-star">*</span></span>
            <textarea id="import-raw-text" rows="7" placeholder="วางข้อมูลที่นี่ เช่น:\nTH8899001122B  RCP-20261111-001\nEF582568151TH  081-234-5678\nJTTH208578789576  อับดุลเลาะห์"></textarea>
            <div id="import-preview-box" style="margin-top:8px;padding:8px 12px;border-radius:8px;background:var(--card-sub);border:1px solid var(--line);font-size:12px;display:none"></div>
          </label>
        </div>

        <div class="form-actions" style="display:flex;justify-content:space-between;align-items:center;border-top:1px solid var(--line);padding-top:14px">
          <span id="import-status-text" class="muted" style="font-size:12px">ยังไม่ได้นำเข้า</span>
          <div style="display:flex;gap:10px">
            <button type="button" class="btn" id="btn-cancel-import">ยกเลิก</button>
            <button type="button" class="btn primary" id="btn-execute-import" style="gap:6px">
              <span>✓ นำเข้าและอัปเดตสถานะจัดส่ง</span>
            </button>
          </div>
        </div>
      </div>
    `;

    modal('📥 นำเข้าเลขพัสดุเป็นชุด (Batch Tracking Import)', modalHtml, true);
    $('#btn-cancel-import')?.addEventListener('click', closeModal);

    const rawArea=$('#import-raw-text');
    const previewBox=$('#import-preview-box');
    const statusText=$('#import-status-text');

    const updateLivePreview=()=>{
      const raw=(rawArea?.value||'').trim();
      if(!raw){
        if(previewBox)previewBox.style.display='none';
        if(statusText)statusText.textContent='ยังไม่ได้ระบุข้อมูล';
        return;
      }
      const items=parseTrackingInput(raw);
      if(items.length>0){
        previewBox.style.display='block';
        previewBox.innerHTML=`
          <div style="color:var(--accent-text);font-weight:750;margin-bottom:5px">✓ ตรวจพบ ${num(items.length)} รายการที่พร้อมนำเข้า:</div>
          <div style="display:grid;gap:4px;max-height:120px;overflow-y:auto;padding-right:4px">
            ${items.slice(0,5).map((it,idx)=>`
              <div style="display:flex;align-items:center;gap:8px;background:rgba(255,255,255,.05);padding:3px 8px;border-radius:5px">
                <span class="muted">${idx+1}.</span>
                <span>เลขพัสดุ: <strong style="font-family:monospace;color:var(--text)">${esc(it.tracking_no)}</strong></span>
                <span class="muted">➔</span>
                <span>อ้างอิง: <span class="pill" style="font-size:11px;padding:1px 6px">${esc(it.match)}</span></span>
              </div>
            `).join('')}
            ${items.length>5?`<div class="muted" style="font-size:11px;margin-top:2px">…และอีก ${num(items.length-5)} รายการ</div>`:''}
          </div>
        `;
        if(statusText)statusText.textContent=`พร้อมนำเข้า ${num(items.length)} รายการ`;
      } else {
        previewBox.style.display='block';
        previewBox.innerHTML=`<span style="color:#eab308">⚠️ ยังไม่พบรูปแบบคู่เลขพัสดุกับข้อมูลอ้างอิง กรุณาตรวจสอบข้อความ</span>`;
        if(statusText)statusText.textContent='ยังไม่พบข้อมูลที่ตรงรูปแบบ';
      }
    };

    rawArea?.addEventListener('input', updateLivePreview);

    $('#import-file-input')?.addEventListener('change', e=>{
      const file=e.target.files?.[0];
      if(!file)return;
      const reader=new FileReader();
      reader.onload=evt=>{
        rawArea.value=evt.target.result;
        updateLivePreview();
      };
      reader.readAsText(file);
    });

    $('#btn-execute-import')?.addEventListener('click', async ()=>{
      const raw=(rawArea?.value||'').trim();
      if(!raw){
        toast('กรุณาระบุข้อมูลเลขพัสดุในช่องข้อความ', true);
        return;
      }

      const items=parseTrackingInput(raw);

      if(!items.length){
        toast('ไม่พบรูปแบบ "เลขพัสดุ และ ข้อมูลอ้างอิง" ในข้อความที่ระบุ กรุณาตรวจสอบ', true);
        return;
      }

      const btn=$('#btn-execute-import');
      btn.disabled=true;
      btn.textContent='กำลังนำเข้าและจับคู่ข้อมูล…';

      try{
        const courierId=$('#import-courier-select')?.value||'';
        const sentAt=$('#import-sent-date')?.value||today;

        const res=await api('import-tracking',{},'POST',{
          items,
          courier_id:courierId,
          sent_at:sentAt
        });

        closeModal();
        delete state.options.stock_lots;
        toast(`✓ นำเข้าสำเร็จ ${res.updated_count} รายการ${res.failed_count>0?` (ไม่พบ ${res.failed_count} รายการ)`:''}`);
        render();
      }catch(err){
        toast(err.message,true);
        btn.disabled=false;
        btn.innerHTML='<span>✓ นำเข้าและอัปเดตสถานะจัดส่ง</span>';
      }
    });
  }
  function openUpload(module,id){
    modal('แนบไฟล์ / หลักฐาน',`<form id="upload-form" class="stack" style="display:grid;gap:16px"><label>เลือกไฟล์ PNG / JPG / WEBP / PDF ขนาดสูงสุด 10 MB<input type="file" name="file" accept="image/png,image/jpeg,image/webp,application/pdf" required></label><div class="secondary-note">ไฟล์ถูกเก็บนอกโฟลเดอร์ Public และเปิดผ่าน API ที่ตรวจสิทธิ์เท่านั้น</div><div class="form-actions"><button type="button" class="btn" id="cancel-modal">ยกเลิก</button><button type="submit" class="btn primary">อัปโหลด</button></div></form>`);
    $('#cancel-modal').onclick=closeModal;
    $('#upload-form').onsubmit=async e=>{e.preventDefault();const form=new FormData(e.target);const url=new URL(location.pathname,location.href);url.searchParams.set('api','upload');url.searchParams.set('module',module);url.searchParams.set('id',id);
      try{const r=await fetch(url,{method:'POST',headers:{'X-CSRF-Token':csrf()},body:form,credentials:'same-origin'});const data=await r.json();if(!r.ok)throw new Error(data.error||'Upload failed');closeModal();toast('อัปโหลดไฟล์สำเร็จ');render();}
      catch(err){toast(err.message,true);}
    };
  }
  async function openMovement(lotId=''){
    const [r,campOpts]=await Promise.all([
      api('options',{module:'stock_lots'}),
      optionNames('campaigns').catch(()=>({}))
    ]);
    const today=fmtIsoDate(new Date());
    modal('บันทึกเคลื่อนไหวสต็อก',`<form id="movement-form" class="stack"><div class="form-grid"><label class="form-field field-full"><span class="field-title">ล็อตสินค้าฮาดียะห์ <span class="req-star">*</span></span><select name="lot_id" required><option value="">— เลือกล็อตสินค้าฮาดียะห์ —</option>${r.items.map(x=>`<option value="${esc(x.id)}" ${lotId===x.id?'selected':''}>${esc(x.name)}</option>`).join('')}</select></label><label class="form-field"><span class="field-title">ประเภทการเคลื่อนไหว <span class="req-star">*</span></span><select name="type"><option value="receive">📥 รับเข้าสต็อก (+)</option><option value="issue">📤 จ่ายออก (-)</option><option value="adjust">⚖️ ปรับยอดคงเหลือ (=)</option></select></label><label class="form-field"><span class="field-title">จำนวน (ชิ้น) <span class="req-star">*</span></span><input type="number" name="quantity" required min="0" step="1" value="1" placeholder="ระบุจำนวนชิ้น เช่น 10"></label><label class="form-field"><span class="field-title">แคมเปญที่เกี่ยวข้อง (ถ้ามี)</span><select name="campaign_id"><option value="">— ไม่ระบุ / ตามล็อตเดิม —</option>${Object.entries(campOpts||{}).map(([cid,cname])=>`<option value="${esc(cid)}">${esc(cname)}</option>`).join('')}</select></label><label class="form-field"><span class="field-title">วันที่ทำรายการ</span><input type="date" name="move_date" value="${esc(today)}"></label><label class="form-field field-full"><span class="field-title">หมายเหตุ / เลขเอกสารอ้างอิง</span><input name="reason" maxlength="1000" placeholder="เช่น รับของเข้าจากโรงพิมพ์ล็อตใหม่ (เว้นว่างได้)"></label></div><p class="secondary-note">การบันทึกจะอัปเดตยอดคงเหลือในล็อตและเพิ่มรายการในประวัติเคลื่อนไหวสต็อกพร้อมกันทันที</p><div class="form-actions"><button class="btn" type="button" id="cancel-modal">ยกเลิก</button><button class="btn primary" type="submit">บันทึก</button></div></form>`);
    $('#cancel-modal').onclick=closeModal;$('#movement-form').onsubmit=async e=>{e.preventDefault();try{await api('inventory',{},'POST',formData(e.target));delete state.options.stock_lots;closeModal();toast('บันทึกเคลื่อนไหวสต็อกสำเร็จ');render();}catch(err){toast(err.message,true);}};
  }
  let cachedThailandGeo = null;
  async function loadThailandGeo(){
    if(cachedThailandGeo) return cachedThailandGeo;
    const res = await fetch('assets/thailand-map.json', {credentials:'same-origin'});
    if(!res.ok) throw new Error('ไม่สามารถโหลดข้อมูลพิกัดแผนที่ประเทศไทยได้');
    cachedThailandGeo = await res.json();
    return cachedThailandGeo;
  }
  const regionLabelLookup = {
    south:'ภาคใต้', bkk_metro:'กรุงเทพฯ และปริมณฑล', central:'ภาคกลาง',
    northeast:'ภาคตะวันออกเฉียงเหนือ', north:'ภาคเหนือ', east:'ภาคตะวันออก', west:'ภาคตะวันตก', unknown:'ไม่ระบุจังหวัด'
  };
  let repCampaignMode = 'share';
  let repProvinceSort = 'amount';
  let repRegionFilter = 'all';

  async function reports(){
    const [a, thGeo] = await Promise.all([
      api('summary',{...(state.dateFrom?{date_from:state.dateFrom}:{}),...(state.dateTo?{date_to:state.dateTo}:{})}),
      loadThailandGeo().catch(()=>null)
    ]);
    const c=a.counts||{};
    const periodNote=(state.dateFrom||state.dateTo)?`ช่วงวันที่ ${state.dateFrom||'เริ่มต้น'} ถึง ${state.dateTo||'ปัจจุบัน'}`:'ข้อมูลสะสมทุกช่วงเวลา';
    const activeProvinces=(a.by_province||[]).filter(p=>p.province&&p.province!=='ไม่ระบุจังหวัด'&&p.region&&p.region!=='unknown');
    const activeRegions=(a.by_region||[]).filter(r=>r.region!=='unknown'&&(Number(r.amount_satang)||0)>0);
    const stats=[
      ['ยอดบริจาครวมทั้งหมด',money(a.confirmed_satang),'donations',`รวม ${num(a.confirmed_count||0)} รายการบริจาค`],
      ['ค่าเฉลี่ยต่อรายการบริจาค',money(a.avg_donation_satang||0),'donations',`คำนวณจาก ${num(a.confirmed_count||0)} รายการ`],
      ['ผู้บริจาคที่ร่วมบริจาค',`${num(a.unique_donors_count||0)} คน`,'contacts',`จากฐานสมาชิกทั้งหมด ${num(c.contacts||0)} คน`],
      ['พื้นที่ผู้บริจาคทั่วประเทศ',`${num(activeProvinces.length)} จังหวัด`,'campaigns',`ครอบคลุม ${num(activeRegions.length)} ภูมิภาค`]
    ];
    const trend=buildTrendChart(a.by_month, a.by_month_counts||{}, 'ไม่มีรายการบริจาคที่ยืนยันในช่วงเวลานี้', currentChartMode);
    const campDetails=Array.isArray(a.campaign_details)?a.campaign_details:[];
    const provinces=Array.isArray(a.by_province)?a.by_province:[];
    const regions=Array.isArray(a.by_region)?a.by_region:[];

    const provDataMap={};
    provinces.forEach(p=>{provDataMap[p.province]=p;});
    const geoProvMap={};
    if(thGeo?.provinces){thGeo.provinces.forEach(gp=>{geoProvMap[gp.th]=gp;});}

    const renderCampaignList=(mode)=>{
      if(!campDetails.length)return '<div class="empty">ไม่มีข้อมูลโครงการในช่วงเวลานี้</div>';
      const maxAmt=Math.max(1,...campDetails.map(x=>Number(x.amount_satang)||0));
      return `<div class="reports-camp-grid">${campDetails.slice(0,10).map((cam,idx)=>{
        const amt=Number(cam.amount_satang)||0;
        const cnt=Number(cam.count)||0;
        const avgAmt=cnt>0?Math.round(amt/cnt):0;
        const goal=Number(cam.goal_satang)||0;
        const hasGoal=goal>0;
        const goalPct=hasGoal?Math.round((amt/goal)*100):0;
        const barPct=mode==='goal'
          ?(hasGoal?Math.min(100,Math.max(0,goalPct)):Math.min(100,Math.max(0,Math.round((amt/maxAmt)*100))))
          :Math.min(100,Math.max(0,Math.round((amt/maxAmt)*100)));
        const rankCls=idx===0?'top-1':idx===1?'top-2':idx===2?'top-3':'';
        const overGoal=mode==='goal'&&hasGoal&&goalPct>=100;
        const metaRight=mode==='goal'
          ?(hasGoal?`เป้าหมาย ${money(goal)}`:'ไม่จำกัดเป้าหมาย')
          :`เฉลี่ย ${money(avgAmt)}/รายการ`;
        return `<div class="rank-card">
          <div class="rank-row-top">
            <div class="rank-left">
              <span class="rank-num ${rankCls}">${idx+1}</span>
              <div class="rank-title-wrap">
                <div class="rank-title">${esc(cam.name)} ${hasGoal&&goalPct>=100?'<span class="pill green">ทะลุเป้าหมาย</span>':''}</div>
                <div class="rank-meta"><span>${num(cnt)} รายการยืนยัน</span><span>·</span><span>${esc(metaRight)}</span></div>
              </div>
            </div>
            <div class="rank-right">
              <strong class="rank-amount">${money(amt)}</strong>
              <span class="rank-share">${mode==='goal'&&hasGoal?`${num(goalPct)}% ของเป้า`:`${cam.share_pct||0}% ของยอดรวม`}</span>
            </div>
          </div>
          <div class="progress-line compact"><div class="w-pct-${barPct} ${overGoal?'goal-over':''}"></div></div>
        </div>`;
      }).join('')}</div>`;
    };

    const regionMapMeta={};
    regions.forEach(r=>{regionMapMeta[r.region]=r;});
    const maxProvAmt=Math.max(1,...activeProvinces.map(p=>Number(p.amount_satang)||0));
    const provHeatClass=(provName)=>{
      const amt=Number(provDataMap[provName]?.amount_satang||0);
      if(amt<=0)return 'heat-0';
      const norm=Math.sqrt(amt/maxProvAmt);
      if(norm>=0.82)return 'heat-4';
      if(norm>=0.56)return 'heat-3';
      if(norm>=0.32)return 'heat-2';
      return 'heat-1';
    };

    const buildRealThailandMapSvg=()=>{
      if(!thGeo?.provinces?.length){
        return '<div class="empty">ไม่พบข้อมูลแผนที่จังหวัด</div>';
      }
      const [vx,vy,vw,vh]=thGeo.viewBox||[0,0,608,1080];
      const pathsHtml=thGeo.provinces.map(gp=>{
        const pStat=provDataMap[gp.th];
        const hCls=provHeatClass(gp.th);
        const dimCls=(repRegionFilter!=='all'&&gp.reg!==repRegionFilter)?'dimmed':'';
        const tip=pStat
          ?`${gp.th} (${regionLabelLookup[gp.reg]||''}) — ยอด ${money(pStat.amount_satang)} | ผู้บริจาค ${num(pStat.donor_count)} คน (${num(pStat.count)} บิล)`
          :`${gp.th} (${regionLabelLookup[gp.reg]||''}) — ยังไม่มีรายการบริจาคในช่วงเวลานี้`;
        return `<path class="th-prov-path ${hCls} ${dimCls}" data-prov-poly="${esc(gp.th)}" data-prov-reg="${esc(gp.reg)}" d="${gp.d}"><title>${esc(tip)}</title></path>`;
      }).join('');

      // Place proportional markers + non-overlapping labels for top provinces
      const placedLabels=[];
      const pinsHtml=activeProvinces.map((p,idx)=>{
        const gp=geoProvMap[p.province];
        if(!gp)return '';
        const ratio=Math.sqrt((Number(p.amount_satang)||0)/maxProvAmt);
        const rDot=Math.round(5 + ratio*6);
        const rPulse=rDot+6;
        let showLbl=false;
        if(idx<8){
          const tooClose=placedLabels.some(([px,py])=>Math.abs(px-gp.cx)<85 && Math.abs(py-gp.cy)<30);
          if(!tooClose){
            showLbl=true;
            placedLabels.push([gp.cx,gp.cy]);
          }
        }
        const lx=gp.cx>=290?gp.cx+rDot+6:gp.cx-rDot-6;
        const anchor=gp.cx>=290?'start':'end';
        return `<g class="th-prov-pin" data-prov="${esc(p.province)}" data-reg="${esc(p.region)}">
          <circle class="pin-pulse" cx="${gp.cx}" cy="${gp.cy}" r="${rPulse}"></circle>
          <circle class="pin-dot" cx="${gp.cx}" cy="${gp.cy}" r="${rDot}"></circle>
          ${showLbl?`<text class="th-map-label" x="${lx}" y="${gp.cy+5}" text-anchor="${anchor}">${esc(p.province)}</text>`:''}
        </g>`;
      }).join('');

      return `<div class="th-map-viewport" id="th-map-viewport">
        <div class="th-map-badge" id="th-map-badge">77 จังหวัด · ซูม 1.0×</div>
        <div class="th-map-controls">
          <button type="button" class="th-zoom-btn" id="th-zoom-in" title="ซูมเข้า (+)">＋</button>
          <button type="button" class="th-zoom-btn" id="th-zoom-out" title="ซูมออก (−)">−</button>
          <button type="button" class="th-zoom-btn" id="th-zoom-reset" title="รีเซ็ตมุมมองทั้งประเทศ">⟲</button>
        </div>
        <svg class="th-map-svg" id="th-real-svg" viewBox="${vx} ${vy} ${vw} ${vh}" role="img" aria-label="แผนที่ขอบเขต 77 จังหวัดประเทศไทย">
          <g id="th-provinces-layer">${pathsHtml}</g>
          <g id="th-pins-layer">${pinsHtml}</g>
        </svg>
      </div>`;
    };

    const renderProvinceList=(sortMode,regFilter)=>{
      const filtered=provinces.filter(p=>regFilter==='all'||p.region===regFilter);
      if(!filtered.length)return '<div class="empty">ไม่มีข้อมูลผู้บริจาคในภูมิภาคที่เลือก</div>';
      const sorted=[...filtered].sort((x,y)=>sortMode==='donors'
        ?(y.donor_count-x.donor_count || y.amount_satang-x.amount_satang)
        :(y.amount_satang-x.amount_satang || y.donor_count-x.donor_count));
      const maxVal=Math.max(1,...sorted.map(x=>sortMode==='donors'?(Number(x.donor_count)||0):(Number(x.amount_satang)||0)));
      return `<div class="rank-list prov-scroll-list">${sorted.map((p,idx)=>{
        const val=sortMode==='donors'?(Number(p.donor_count)||0):(Number(p.amount_satang)||0);
        const pct=Math.min(100,Math.max(0,Math.round((val/maxVal)*100)));
        const rankCls=idx===0?'top-1':idx===1?'top-2':idx===2?'top-3':'';
        return `<div class="rank-card" data-prov-row="${esc(p.province)}">
          <div class="rank-row-top">
            <div class="rank-left">
              <span class="rank-num ${rankCls}">${idx+1}</span>
              <div class="rank-title-wrap">
                <div class="rank-title">${esc(p.province)} <span class="pill">${esc(p.region_label)}</span></div>
                <div class="rank-meta">
                  <span>ผู้บริจาค ${num(p.donor_count)} คน</span>
                  <span>·</span>
                  <span>${num(p.count)} รายการ</span>
                  <span>·</span>
                  <span>เฉลี่ย ${money(p.avg_satang)}/บิล</span>
                </div>
              </div>
            </div>
            <div class="rank-right">
              <strong class="rank-amount">${sortMode==='donors'?`${num(p.donor_count)} คน`:money(p.amount_satang)}</strong>
              <span class="rank-share">${sortMode==='donors'?money(p.amount_satang):`${p.share_pct}% ของยอดรวม`}</span>
            </div>
          </div>
          <div class="progress-line compact"><div class="w-pct-${pct}"></div></div>
        </div>`;
      }).join('')}</div>`;
    };

    const topProv=activeProvinces[0]||provinces[0]||null;
    const defaultInspectorHtml=topProv
      ?`<div class="th-map-inspector-title"><span>📍 อันดับ 1: ${esc(topProv.province)}</span><span class="pill green">${esc(topProv.region_label)}</span></div>
        <div class="th-map-inspector-metrics"><span>ยอดรวม: <strong>${money(topProv.amount_satang)}</strong> (${topProv.share_pct}%)</span><span>ผู้บริจาค: <strong>${num(topProv.donor_count)} คน</strong></span><span>จำนวน: <strong>${num(topProv.count)} บิล</strong></span></div>`
      :`<div class="th-map-inspector-title"><span>📍 แผนที่ผู้บริจาคประเทศไทย</span></div><div class="th-map-inspector-metrics"><span>คลิกภูมิภาคหรือจุดจังหวัดบนแผนที่เพื่อดูรายละเอียด</span></div>`;

    const box=$('#page-content');
    box.innerHTML=header('ANALYTICS / EXECUTIVE REPORTS','รายงานวิเคราะห์ผู้บริหาร','วิเคราะห์แนวโน้มยอดบริจาค เปรียบเทียบโครงการตามเป้าหมาย และแผนที่จังหวัดผู้บริจาค',roleAllows('donations',true)?btn('＋ เพิ่มรายการบริจาค','new-donation','primary'):'')+
      renderDateFilterBar()+
      `<div class="stat-grid">${stats.map(([name,val,mod,sub])=>`<div class="stat-card"><div class="stat-top">${esc(name)}<span class="stat-icon">${icons[mod]}</span></div><div class="stat-num">${esc(val)}</div><div class="stat-sub">${esc(sub)}</div></div>`).join('')}</div>

      <section class="panel reports-trend-panel analytics-panel-mb">
        <div class="panel-head">
          <div><h3>แนวโน้มยอดบริจาครายเดือน</h3><small>${esc(periodNote)} · ยอดเงินรวม <strong>${money(trend.totalSatang)}</strong> · จำนวน <strong>${num(trend.totalCount)}</strong> รายการ</small></div>
          <div class="chart-toggle-pill">
            <button type="button" class="chart-mode-btn ${currentChartMode==='amount'?'active':''}" data-rep-chart-mode="amount">฿ ยอดเงิน</button>
            <button type="button" class="chart-mode-btn ${currentChartMode==='count'?'active':''}" data-rep-chart-mode="count"># จำนวนรายการ</button>
          </div>
        </div>
        <div class="bars" id="rep-trend-bars">${trend.html}</div>
      </section>

      <section class="panel reports-camp-panel analytics-panel-mb">
        <div class="panel-head">
          <div><h3>ยอดบริจาคแยกตามโครงการ</h3><small>${esc(periodNote)}</small></div>
          <div class="panel-head-actions">
            <div class="chart-toggle-pill">
              <button type="button" class="chart-mode-btn ${repCampaignMode==='share'?'active':''}" data-camp-mode="share">สัดส่วนรวม</button>
              <button type="button" class="chart-mode-btn ${repCampaignMode==='goal'?'active':''}" data-camp-mode="goal">% เป้าหมาย</button>
            </div>
            <button type="button" class="btn small" data-analytics-export="campaigns" title="ส่งออกสรุปยอดตามโครงการเป็น CSV">⇩ CSV</button>
          </div>
        </div>
        <div id="rep-campaign-box">${renderCampaignList(repCampaignMode)}</div>
      </section>

      <section class="panel analytics-panel-mb">
        <div class="panel-head">
          <div>
            <h3>🗺️ แผนที่ประเทศไทยจริง 77 จังหวัด และอันดับพื้นที่ผู้บริจาค (Thailand GIS Choropleth)</h3>
            <small>ซูมเข้า-ออกด้วยลูกกลิ้งเมาส์ ลากเพื่อเลื่อนแผนที่ หรือคลิกเลือกจังหวัด/ภูมิภาคเพื่อดูยอดบริจาคเชิงลึก · ${esc(periodNote)}</small>
          </div>
          <div class="panel-head-actions">
            <div class="chart-toggle-pill">
              <button type="button" class="chart-mode-btn ${repProvinceSort==='amount'?'active':''}" data-prov-sort="amount">฿ ยอดบริจาค</button>
              <button type="button" class="chart-mode-btn ${repProvinceSort==='donors'?'active':''}" data-prov-sort="donors">♙ จำนวนผู้บริจาค</button>
            </div>
            <button type="button" class="btn small" data-analytics-export="provinces">⇩ ส่งออก CSV จังหวัด</button>
          </div>
        </div>

        <div class="geo-layout">
          <div class="th-map-stage">
            <div id="th-map-wrap">${buildRealThailandMapSvg()}</div>
            <div class="th-map-legend">
              <span>ความหนาแน่นยอดบริจาครายจังหวัด</span>
              <span class="legend-scale">฿0 <i class="legend-swatch h0"></i><i class="legend-swatch h1"></i><i class="legend-swatch h2"></i><i class="legend-swatch h3"></i><i class="legend-swatch h4"></i> สูงสุด</span>
            </div>
            <div class="th-map-inspector" id="th-map-inspector">${defaultInspectorHtml}</div>
          </div>

          <div>
            <div class="region-chips" id="rep-region-chips">
              <button type="button" class="region-chip ${repRegionFilter==='all'?'active':''}" data-reg-chip="all">ทุกภูมิภาค <small>(${num(activeProvinces.length)} จังหวัด)</small></button>
              ${regions.map(r=>`<button type="button" class="region-chip ${repRegionFilter===r.region?'active':''}" data-reg-chip="${esc(r.region)}">${esc(r.label)} <small>(${money(r.amount_satang)})</small></button>`).join('')}
            </div>
            <div id="rep-province-box">${renderProvinceList(repProvinceSort,repRegionFilter)}</div>
          </div>
        </div>
      </section>

      <section class="panel"><h3>⇩ ส่งออกฐานข้อมูลดิบตามโมดูล (CSV สำหรับ Excel)</h3><p class="muted">คลิกเพื่อดาวน์โหลดไฟล์ CSV รายการข้อมูลดิบ (${esc(periodNote)})</p><div class="quick-actions">${['donations','contacts','campaigns','hadeeya','stock_lots','shipments'].filter(roleAllows).map(m=>btn('⇩ ส่งออก '+labelFor(m),'export-'+m)).join('')}</div></section>`;

    // Wire Monthly Trend toggle
    box.querySelectorAll('[data-rep-chart-mode]').forEach(b => {
      b.onclick = () => {
        currentChartMode = b.dataset.repChartMode;
        box.querySelectorAll('[data-rep-chart-mode]').forEach(x => x.classList.toggle('active', x.dataset.repChartMode === currentChartMode));
        const updated = buildTrendChart(a.by_month, a.by_month_counts||{}, 'ไม่มีรายการบริจาคที่ยืนยันในช่วงเวลานี้', currentChartMode);
        const barsEl = $('#rep-trend-bars');
        if(barsEl) barsEl.innerHTML = updated.html;
      };
    });

    // Wire Campaign Mode toggle
    box.querySelectorAll('[data-camp-mode]').forEach(b => {
      b.onclick = () => {
        repCampaignMode = b.dataset.campMode;
        box.querySelectorAll('[data-camp-mode]').forEach(x => x.classList.toggle('active', x.dataset.campMode === repCampaignMode));
        const el = $('#rep-campaign-box');
        if(el) el.innerHTML = renderCampaignList(repCampaignMode);
      };
    });

    // Interactive GIS Camera (Zoom / Pan / Region Auto-Zoom)
    const svgEl = $('#th-real-svg');
    const viewportEl = $('#th-map-viewport');
    const badgeEl = $('#th-map-badge');
    const [baseX, baseY, baseW, baseH] = thGeo?.viewBox || [0, 0, 608, 1080];
    let cam = { x: baseX, y: baseY, w: baseW, h: baseH };

    const applyCamera = () => {
      if(!svgEl) return;
      cam.w = Math.max(baseW / 9, Math.min(baseW, cam.w));
      cam.h = cam.w * (baseH / baseW);
      cam.x = Math.max(baseX - cam.w * 0.25, Math.min(baseX + baseW - cam.w * 0.75, cam.x));
      cam.y = Math.max(baseY - cam.h * 0.25, Math.min(baseY + baseH - cam.h * 0.75, cam.y));
      svgEl.setAttribute('viewBox', `${cam.x.toFixed(1)} ${cam.y.toFixed(1)} ${cam.w.toFixed(1)} ${cam.h.toFixed(1)}`);
      if(badgeEl){
        const z = (baseW / cam.w).toFixed(1);
        const regTitle = repRegionFilter !== 'all' ? (regionLabelLookup[repRegionFilter] || '77 จังหวัด') : '77 จังหวัด';
        badgeEl.textContent = `${regTitle} · ซูม ${z}×`;
      }
    };

    const zoomAt = (factor, anchorX = cam.x + cam.w / 2, anchorY = cam.y + cam.h / 2) => {
      const nextW = Math.max(baseW / 9, Math.min(baseW, cam.w * factor));
      const nextH = nextW * (baseH / baseW);
      const rx = (anchorX - cam.x) / cam.w;
      const ry = (anchorY - cam.y) / cam.h;
      cam.w = nextW;
      cam.h = nextH;
      cam.x = anchorX - rx * nextW;
      cam.y = anchorY - ry * nextH;
      applyCamera();
    };

    const fitMapBbox = (bbox, padFactor = 0.22) => {
      if(!bbox) {
        cam = { x: baseX, y: baseY, w: baseW, h: baseH };
        applyCamera();
        return;
      }
      const [x1, y1, x2, y2] = bbox;
      const bw = Math.max(45, x2 - x1);
      const bh = Math.max(60, y2 - y1);
      const cx = (x1 + x2) / 2;
      const cy = (y1 + y2) / 2;
      const aspect = baseW / baseH;
      let targetW = bw * (1 + padFactor * 2);
      let targetH = bh * (1 + padFactor * 2);
      if(targetW / targetH > aspect) {
        targetH = targetW / aspect;
      } else {
        targetW = targetH * aspect;
      }
      cam.w = Math.max(baseW / 8, Math.min(baseW, targetW));
      cam.h = cam.w / aspect;
      cam.x = cx - cam.w / 2;
      cam.y = cy - cam.h / 2;
      applyCamera();
    };

    $('#th-zoom-in')?.addEventListener('click', () => zoomAt(0.7));
    $('#th-zoom-out')?.addEventListener('click', () => zoomAt(1.42));
    $('#th-zoom-reset')?.addEventListener('click', () => {
      repRegionFilter = 'all';
      fitMapBbox(null);
      syncRegionUI(false);
    });

    if(viewportEl && svgEl){
      viewportEl.addEventListener('wheel', e => {
        e.preventDefault();
        const rect = svgEl.getBoundingClientRect();
        const px = (e.clientX - rect.left) / Math.max(1, rect.width);
        const py = (e.clientY - rect.top) / Math.max(1, rect.height);
        const ax = cam.x + px * cam.w;
        const ay = cam.y + py * cam.h;
        zoomAt(e.deltaY < 0 ? 0.8 : 1.25, ax, ay);
      }, { passive: false });

      let dragState = null;
      let didDrag = false;
      viewportEl.addEventListener('pointerdown', e => {
        if(e.target.closest('.th-map-controls') || e.button !== 0) return;
        dragState = { pointerId: e.pointerId, startX: e.clientX, startY: e.clientY, camX: cam.x, camY: cam.y, captured: false };
        didDrag = false;
      });
      viewportEl.addEventListener('pointermove', e => {
        if(!dragState || e.pointerId !== dragState.pointerId) return;
        const dxPx = e.clientX - dragState.startX;
        const dyPx = e.clientY - dragState.startY;
        if(!didDrag && (Math.abs(dxPx) > 4 || Math.abs(dyPx) > 4)) {
          didDrag = true;
          viewportEl.classList.add('dragging');
          try { viewportEl.setPointerCapture(e.pointerId); dragState.captured = true; } catch(_) {}
        }
        if(!didDrag) return;
        const rect = svgEl.getBoundingClientRect();
        cam.x = dragState.camX - (dxPx / Math.max(1, rect.width)) * cam.w;
        cam.y = dragState.camY - (dyPx / Math.max(1, rect.height)) * cam.h;
        applyCamera();
      });
      const endDrag = e => {
        if(dragState && dragState.captured) {
          try { viewportEl.releasePointerCapture(e.pointerId); } catch(_) {}
        }
        dragState = null;
        viewportEl.classList.remove('dragging');
      };
      viewportEl.addEventListener('pointerup', endDrag);
      viewportEl.addEventListener('pointercancel', endDrag);
      viewportEl.addEventListener('click', e => {
        if(didDrag){
          e.stopPropagation();
          didDrag = false;
        }
      }, true);
    }

    const inspectProvince = (provName) => {
      const insp = $('#th-map-inspector');
      if(!insp) return;
      const p = provDataMap[provName];
      const gp = geoProvMap[provName];
      const regLbl = p?.region_label || regionLabelLookup[gp?.reg] || 'ประเทศไทย';
      if(p){
        insp.innerHTML = `<div class="th-map-inspector-title"><span>📍 จังหวัด${esc(provName)}</span><span class="pill green">${esc(regLbl)}</span></div>
          <div class="th-map-inspector-metrics"><span>ยอดรวม: <strong>${money(p.amount_satang)}</strong> (${p.share_pct}%)</span><span>ผู้บริจาค: <strong>${num(p.donor_count)} คน</strong></span><span>จำนวน: <strong>${num(p.count)} บิล</strong></span></div>`;
      } else {
        insp.innerHTML = `<div class="th-map-inspector-title"><span>📍 จังหวัด${esc(provName)}</span><span class="pill">${esc(regLbl)}</span></div>
          <div class="th-map-inspector-metrics"><span>ยอดรวม: <strong>฿0.00</strong></span><span>ยังไม่มีรายการบริจาคยืนยันในช่วงเวลานี้</span></div>`;
      }
      box.querySelectorAll('.th-prov-path').forEach(el => el.classList.toggle('active-prov', el.dataset.provPoly === provName));
      box.querySelectorAll('.th-prov-pin').forEach(pin => pin.classList.toggle('active-pin', pin.dataset.prov === provName));
      box.querySelectorAll('[data-prov-row]').forEach(row => row.classList.toggle('active-prov-row', row.dataset.provRow === provName));
    };

    const inspectRegion = (regKey) => {
      const r = regionMapMeta[regKey];
      const insp = $('#th-map-inspector');
      if(!r || !insp) return;
      insp.innerHTML = `<div class="th-map-inspector-title"><span>🗺️ ${esc(r.label)}</span><span class="pill blue">${num(r.province_count)} จังหวัดที่ร่วมบริจาค</span></div>
        <div class="th-map-inspector-metrics"><span>ยอดรวม: <strong>${money(r.amount_satang)}</strong> (${r.share_pct}%)</span><span>ผู้บริจาค: <strong>${num(r.donor_count)} คน</strong></span><span>จำนวน: <strong>${num(r.count)} บิล</strong></span></div>`;
    };

    function wireProvinceRowHover(){
      box.querySelectorAll('[data-prov-row]').forEach(row => {
        const pName = row.dataset.provRow;
        row.addEventListener('mouseenter', () => inspectProvince(pName));
        row.addEventListener('click', () => {
          inspectProvince(pName);
          const gp = geoProvMap[pName];
          if(gp?.bbox) fitMapBbox(gp.bbox, 0.9);
        });
      });
    }

    const syncRegionUI = (autoZoom = true) => {
      box.querySelectorAll('[data-reg-chip]').forEach(c => c.classList.toggle('active', c.dataset.regChip === repRegionFilter));
      box.querySelectorAll('.th-prov-path').forEach(p => {
        p.classList.toggle('dimmed', repRegionFilter !== 'all' && p.dataset.provReg !== repRegionFilter);
      });
      const pBox = $('#rep-province-box');
      if(pBox) pBox.innerHTML = renderProvinceList(repProvinceSort, repRegionFilter);
      wireProvinceRowHover();
      if(autoZoom){
        if(repRegionFilter === 'all' || repRegionFilter === 'unknown'){
          fitMapBbox(null);
        } else if(thGeo?.regionBboxes?.[repRegionFilter]){
          fitMapBbox(thGeo.regionBboxes[repRegionFilter], 0.16);
        }
      } else {
        applyCamera();
      }
    };

    box.querySelectorAll('[data-prov-sort]').forEach(b => {
      b.onclick = () => {
        repProvinceSort = b.dataset.provSort;
        box.querySelectorAll('[data-prov-sort]').forEach(x => x.classList.toggle('active', x.dataset.provSort === repProvinceSort));
        syncRegionUI(false);
      };
    });

    box.querySelectorAll('[data-reg-chip]').forEach(chip => {
      chip.onclick = () => {
        repRegionFilter = chip.dataset.regChip;
        if(repRegionFilter !== 'all') inspectRegion(repRegionFilter);
        syncRegionUI(true);
      };
    });

    box.querySelectorAll('.th-prov-path').forEach(path => {
      const pName = path.dataset.provPoly;
      path.addEventListener('mouseenter', () => inspectProvince(pName));
      path.addEventListener('click', () => {
        inspectProvince(pName);
        const gp = geoProvMap[pName];
        if(gp?.bbox) fitMapBbox(gp.bbox, 0.95);
      });
    });

    if(repRegionFilter !== 'all' && thGeo?.regionBboxes?.[repRegionFilter]){
      fitMapBbox(thGeo.regionBboxes[repRegionFilter], 0.16);
    }
    wireProvinceRowHover();
    wireDateFilterBar();

    // Wire Analytics CSV Exports
    box.querySelectorAll('[data-analytics-export]').forEach(b => {
      b.onclick = () => {
        const type = b.dataset.analyticsExport;
        const u = new URL(location.pathname, location.href);
        u.searchParams.set('api', 'export-analytics');
        u.searchParams.set('type', type);
        if(state.dateFrom) u.searchParams.set('date_from', state.dateFrom);
        if(state.dateTo) u.searchParams.set('date_to', state.dateTo);
        location.href = u.toString();
      };
    });

    box.querySelectorAll('[data-action^="export-"]').forEach(b=>b.onclick=()=>{
      const mod=b.dataset.action.replace('export-','');
      const u=new URL(location.pathname,location.href);
      u.searchParams.set('api','export');u.searchParams.set('module',mod);
      if(state.dateFrom)u.searchParams.set('date_from',state.dateFrom);
      if(state.dateTo)u.searchParams.set('date_to',state.dateTo);
      location.href=u.toString();
    });
    box.querySelector('[data-action="new-donation"]')?.addEventListener('click',()=>{navigate('donations');setTimeout(()=>openForm('donations'),100);});
  }
  async function usersPage(){const r=await api('users');
    $('#page-content').innerHTML=header('ADMINISTRATION / ACCESS','ผู้ใช้งานและสิทธิ์','จัดการบัญชีผู้ใช้และบทบาทสำหรับแต่ละฝ่าย',btn('＋ เพิ่มผู้ใช้','add-user','primary'))+`<div class="panel"><div class="panel-head"><h3>บัญชีผู้ใช้งาน (${num(r.total)})</h3></div>${r.items.map(u=>`<div class="role-table"><div><strong>${esc(u.name)}</strong><div class="item-small">${esc(u.username)} · ${esc(state.roles[u.role]||u.role)}</div></div><span class="pill ${u.active?'green':'red'}">${u.active?'ใช้งาน':'ปิดใช้งาน'}</span><button class="btn small" data-user="${esc(u.id)}">แก้ไข</button></div>`).join('')}</div>`;
    $('[data-action="add-user"]').onclick=()=>userForm();document.querySelectorAll('[data-user]').forEach(el=>el.onclick=()=>userForm(r.items.find(x=>x.id===el.dataset.user)));
  }
  function userForm(user=null){const roles=Object.entries(state.roles);modal(user?'แก้ไขผู้ใช้':'เพิ่มผู้ใช้',`<form id="user-form"><div class="form-grid"><label class="form-field"><span class="field-title">ชื่อที่ใช้แสดง <span class="req-star">*</span></span><input name="name" value="${esc(user?.name||'')}" placeholder="เช่น อาหมัด (ฝ่ายการเงิน)" required></label><label class="form-field"><span class="field-title">ชื่อผู้ใช้ (Username) <span class="req-star">*</span></span><input name="username" value="${esc(user?.username||'')}" placeholder="เช่น ahmad.fin (a-z, 0-9, ., _, -)" required pattern="[a-zA-Z0-9._-]{3,40}"></label><label class="form-field"><span class="field-title">บทบาท / สิทธิ์การใช้งาน <span class="req-star">*</span></span><select name="role">${roles.map(([k,v])=>`<option value="${esc(k)}" ${user?.role===k?'selected':''}>${esc(v)}</option>`).join('')}</select></label><label class="form-field"><span class="field-title">สถานะบัญชี <span class="req-star">*</span></span><select name="active"><option value="1" ${user?.active!==false?'selected':''}>เปิดใช้งาน</option><option value="0" ${user?.active===false?'selected':''}>ปิดใช้งาน</option></select></label><label class="form-field field-full"><span class="field-title">${user?'กำหนดรหัสผ่านใหม่':'รหัสผ่านเริ่มต้น'} ${user?'<span class="opt-tag">(เว้นว่างถ้าไม่เปลี่ยน)</span>':'<span class="req-star">*</span>'}</span><input name="password" type="password" minlength="12" placeholder="${user?'เว้นว่างไว้หากต้องการใช้รหัสผ่านเดิม':'ตั้งรหัสผ่านอย่างน้อย 12 ตัวอักษร'}" ${user?'':'required'} autocomplete="new-password"></label></div><div class="form-actions"><button class="btn" type="button" id="cancel-modal">ยกเลิก</button><button class="btn primary" type="submit">บันทึกผู้ใช้</button></div></form>`);
    $('#cancel-modal').onclick=closeModal;$('#user-form').onsubmit=async e=>{e.preventDefault();const d=formData(e.target);d.active=d.active==='1';if(user){d.id=user.id;d.version=user.version;}
      try{await api('users',{},user?'PUT':'POST',d);closeModal();toast('บันทึกบัญชีเรียบร้อย');render();}catch(err){toast(err.message,true);}};
  }
  async function auditPage(){
    const r=await api('audit',{page:state.page});
    const isEnabled = r.enabled !== false;
    const statusBadge = isEnabled
      ? `<span class="top-badge" style="background:rgba(162,187,59,.15);color:var(--accent-text);padding:6px 12px;border-radius:20px;font-size:11.5px;font-weight:750;display:inline-flex;align-items:center;gap:6px"><i style="width:7px;height:7px;background:#89ba32;border-radius:50%;display:inline-block"></i> กำลังบันทึกประวัติ</span>`
      : `<span class="top-badge" style="background:rgba(239,107,99,.18);color:#ef6b63;border:1px solid rgba(239,107,99,.35);padding:6px 12px;border-radius:20px;font-size:11.5px;font-weight:750;display:inline-flex;align-items:center;gap:6px"><i style="width:7px;height:7px;background:#ef6b63;border-radius:50%;display:inline-block"></i> ปิดบันทึกชั่วคราว</span>`;
    
    const iconPause = `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="4" width="4" height="16" rx="1"/><rect x="14" y="4" width="4" height="16" rx="1"/></svg>`;
    const iconPlay = `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polygon points="6 3 20 12 6 21 6 3"/></svg>`;
    const iconTrash = `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>`;
    const iconPauseCircle = `<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#ef6b63" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="10" y1="15" x2="10" y2="9"/><line x1="14" y1="15" x2="14" y2="9"/></svg>`;

    const toggleBtn = isEnabled
      ? `<button type="button" class="btn small" id="toggle-audit-btn" style="border-color:rgba(239,107,99,.5);color:#ef6b63;font-weight:750" title="ปิดการบันทึกประวัติการทำงานเพื่อประหยัดพื้นที่ระหว่างพัฒนา">${iconPause} ปิดเก็บประวัติ (โหมดพัฒนา)</button>`
      : `<button type="button" class="btn small primary" id="toggle-audit-btn" style="font-weight:750" title="เปิดใช้งานการบันทึกประวัติการทำงาน">${iconPlay} เปิดเก็บประวัติ</button>`;

    const clearBtn = `<button type="button" class="btn small danger" id="clear-audit-btn" style="font-weight:750" title="ล้างประวัติการทำงานทั้งหมดและคืนพื้นที่ฐานข้อมูล (VACUUM)">${iconTrash} ล้างประวัติทั้งหมด</button>`;

    const actions = `<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">${statusBadge} ${toggleBtn} ${clearBtn}</div>`;

    let bannerNotice = '';
    if (!isEnabled) {
      bannerNotice = `<div style="margin-bottom:18px;padding:14px 18px;border-radius:12px;background:rgba(239,107,99,.12);border:1px solid rgba(239,107,99,.35);display:flex;align-items:center;gap:12px">
        <span style="display:inline-flex;align-items:center;justify-content:center;flex-shrink:0">${iconPauseCircle}</span>
        <div>
          <div style="font-weight:800;color:var(--text)">ระบบอยู่ในโหมดพัฒนา: ปิดการบันทึกประวัติการทำงานชั่วคราว</div>
          <div class="muted mini" style="margin-top:2px">คุณยังสามารถเพิ่ม แก้ไข และบันทึกข้อมูลในฟอร์มต่างๆ ได้ตามปกติ — ระบบแค่ไม่บันทึก Log ประวัติการทำงานย้อนหลังเพื่อประหยัดพื้นที่ SQLite</div>
        </div>
      </div>`;
    }

    const rows = (r.items && r.items.length)
      ? r.items.map(a=>`<tr><td>${esc(a.created_at)}</td><td>${esc(a.actor_name)}</td><td>${esc(a.module)}</td><td><span class="pill">${esc(a.action)}</span></td><td class="cell-muted">${esc(a.record_id)}</td></tr>`).join('')
      : `<tr><td colspan="5" style="text-align:center;padding:36px;color:var(--muted)">ยังไม่มีรายการประวัติการทำงาน (หรือประวัติถูกล้างแล้ว)</td></tr>`;

    $('#page-content').innerHTML = header('AUDIT / HISTORY','ประวัติการทำงาน','บันทึกการเปลี่ยนแปลงข้อมูลย้อนหลัง', actions) +
      bannerNotice +
      `<section class="panel table-panel">
        <div class="table-wrap">
          <table>
            <thead>
              <tr><th>เวลา UTC</th><th>ผู้ทำรายการ</th><th>โมดูล</th><th>กิจกรรม</th><th>อ้างอิง</th></tr>
            </thead>
            <tbody>${rows}</tbody>
          </table>
        </div>
        <div class="table-footer">
          <span>${num(r.total)} รายการ</span>
          <div class="pagination">
            <button class="btn small" id="prev-page" ${r.page===1?'disabled':''}>ก่อน</button>
            <button class="btn small" id="next-page" ${r.page===r.pages||!r.pages?'disabled':''}>ถัดไป</button>
          </div>
        </div>
      </section>`;

    $('#prev-page').onclick=()=>{state.page--;render();};
    $('#next-page').onclick=()=>{state.page++;render();};

    const handleToggle = async () => {
      try {
        const res = await api('audit', {}, 'POST', { action: 'toggle', enabled: !isEnabled });
        toast(res.message || 'อัปเดตสถานะสำเร็จ');
        render();
      } catch(err) {
        toast(err.message, true);
      }
    };
    $('#toggle-audit-btn')?.addEventListener('click', handleToggle);

    $('#clear-audit-btn')?.addEventListener('click', async () => {
      if (!confirm('ยืนยันล้างประวัติการทำงานทั้งหมดในระบบเพื่อประหยัดพื้นที่ใช่หรือไม่?\n\n(ระบบจะลบข้อมูลล็อกทั้งหมดและรัน VACUUM คืนพื้นที่ฐานข้อมูล SQLite ทันที)')) return;
      try {
        const res = await api('audit', {}, 'POST', { action: 'clear' });
        toast(res.message || 'ล้างประวัติและคืนพื้นที่เรียบร้อย');
        state.page = 1;
        render();
      } catch(err) {
        toast(err.message, true);
      }
    });
  }
  const aiModelList = [
    ['gemini-3.5-flash-lite', 'gemini-3.5-flash-lite · ตัวหลัก (ฟรีวันละ 500 ครั้ง · เร็ว ฉลาดพอดี)'],
    ['gemini-3.1-flash-lite', 'gemini-3.1-flash-lite · สำรอง 1 (ฟรีอีก 500 ครั้ง/วัน · รวมเป็น 1,000)'],
    ['gemini-3.6-flash',      'gemini-3.6-flash · สำรอง 2 (ตัวท็อป กรณี Lite ใช้งานไม่ได้)'],
    ['gemini-2.5-flash',      'gemini-2.5-flash · สำรอง 3 (รวดเร็ว แม่นยำ)'],
    ['gemini-2.5-flash-lite', 'gemini-2.5-flash-lite · สำรอง 4 (ประหยัดโควต้า ตอบไวมาก)'],
    ['gemini-2.0-flash',      'gemini-2.0-flash · สำรอง 5 (เสถียรสูง)']
  ];
  function renderQuotaCard(usage, activeModel){
    const cur = usage?.all?.[activeModel] || usage?.active || {model:activeModel,rpm_used:0,rpm_limit:15,rpm_remaining:15,tpm_used:0,tpm_limit:250000,rpd_used:0,rpd_limit:500,rpd_remaining:500,d_tokens:0};
    const rpdPct = Math.min(100, Math.round((cur.rpd_used / Math.max(1, cur.rpd_limit)) * 100));
    const rpmPct = Math.min(100, Math.round((cur.rpm_used / Math.max(1, cur.rpm_limit)) * 100));
    const tpmPct = Math.min(100, Math.round((cur.tpm_used / Math.max(1, cur.tpm_limit)) * 100));
    const allRows = Object.values(usage?.all || {}).map(m => {
      const pct = Math.min(100, Math.round((m.rpd_used / Math.max(1, m.rpd_limit)) * 100));
      return `<div class="quota-row ${m.model===activeModel?'active':''}" data-qmodel="${esc(m.model)}">
        <div class="quota-model"><strong>${esc(m.model)}</strong>${m.model===activeModel?' <span class="pill green" style="font-size:9px;padding:2px 6px">กำลังใช้งาน</span>':''}</div>
        <div class="quota-metric"><span>RPM</span><strong>${num(m.rpm_used)} / ${num(m.rpm_limit)}</strong></div>
        <div class="quota-metric"><span>TPM</span><strong>${num(m.tpm_used)} / ${num(Math.round(m.tpm_limit/1000))}K</strong></div>
        <div class="quota-metric"><span>RPD (รายวัน)</span><strong>${num(m.rpd_used)} / ${num(m.rpd_limit)}</strong> <small class="muted">(เหลือ ${num(m.rpd_remaining)})</small></div>
        <div class="quota-bar"><div style="width:${pct}%"></div></div>
      </div>`;
    }).join('');
    return `<div class="quota-panel" id="ai-quota-box">
      <div class="quota-head">
        <div>
          <strong>📊 สถานะโควต้าฟรี (Rate Limit & Quota Tracker) · โมเดล <code>${esc(cur.model)}</code></strong>
          <div class="item-small">นับจำนวนการเรียกใช้งานจริงจากระบบนี้เทียบเพดานโควต้าฟรีของ Google AI Studio (อัปเดตอัตโนมัติทุกครั้งที่ค้นหา)</div>
        </div>
        <div style="display:flex;gap:6px;align-items:center">
          <a class="btn small" href="https://aistudio.google.com/rate-limit" target="_blank" rel="noopener">↗ เปิดดูใน Google AI Studio</a>
          <button type="button" class="btn small ghost" id="reset-ai-usage" title="รีเซ็ตตัวนับในระบบ">↺ รีเซ็ตตัวนับ</button>
        </div>
      </div>
      <div class="quota-grid">
        <div class="quota-card">
          <div class="quota-card-top"><span>โควต้าต่อวัน (RPD)</span><span class="pill ${rpdPct>=90?'red':rpdPct>=70?'yellow':'green'}">คงเหลือ ${num(cur.rpd_remaining)} ครั้ง</span></div>
          <div class="quota-num">${num(cur.rpd_used)} <small>/ ${num(cur.rpd_limit)} ครั้ง</small></div>
          <div class="progress-line"><div class="w-pct-${Math.min(100,Math.max(0,Math.round(rpdPct)))}"></div></div>
        </div>
        <div class="quota-card">
          <div class="quota-card-top"><span>โควต้าต่อนาที (RPM)</span><span class="pill">คงเหลือ ${num(cur.rpm_remaining)}/นาที</span></div>
          <div class="quota-num">${num(cur.rpm_used)} <small>/ ${num(cur.rpm_limit)} ครั้ง</small></div>
          <div class="progress-line"><div class="w-pct-${Math.min(100,Math.max(0,Math.round(rpmPct)))}"></div></div>
        </div>
        <div class="quota-card">
          <div class="quota-card-top"><span>โทเคนต่อนาที (TPM)</span><span class="pill">วันนี้ใช้ ${num(cur.d_tokens)} tokens</span></div>
          <div class="quota-num">${num(cur.tpm_used)} <small>/ ${num(Math.round(cur.tpm_limit/1000))}K</small></div>
          <div class="progress-line"><div class="w-pct-${Math.min(100,Math.max(0,Math.round(tpmPct)))}"></div></div>
        </div>
      </div>
      <details class="quota-details">
        <summary>ดูโควต้าของโมเดลสำรองทั้งหมดในระบบ (6 โมเดล)</summary>
        <div class="quota-table">${allRows}</div>
      </details>
    </div>`;
  }
  async function settingsPage(){
    let t=localStorage.getItem('crm-theme')||'premium';
    const isAdmin=state.user?.role==='admin';
    let aiCfg={enabled:false,has_key:false,masked_key:'',model:'gemini-3.5-flash-lite',auto_fallback:true,usage:{},can_edit:isAdmin};
    let dbInfo=null;
    if(isAdmin){try{aiCfg=await api('ai-config');}catch(e){}}
    if(isAdmin){try{dbInfo=await api('db-info');}catch(e){}}
    const fmtKB=b=>b>=1048576?(b/1048576).toFixed(2)+' MB':Math.max(1,Math.round((b||0)/1024))+' KB';
    $('#page-content').innerHTML=header('PREFERENCES / SETTINGS','ตั้งค่าระบบส่วนตัว',isAdmin?'เปลี่ยนธีม รหัสผ่าน สำรองฐานข้อมูล และตั้งค่า Gemini AI ช่วยค้นหา':'เปลี่ยนธีมและรหัสผ่านส่วนตัว')+
      `<div class="dashboard-grid">
        <section class="panel"><h3>ธีมสีแอปพลิเคชัน</h3><p class="muted">ระบบรองรับธีมดั้งเดิม Modern Navy และ Dark Mode</p><div class="form-grid"><button type="button" class="btn ${t==='premium'?'primary':''}" data-theme="premium">◉ Premium Navy + Olive</button><button type="button" class="btn ${t==='classic'?'primary':''}" data-theme="classic">◉ Classic Green + White</button><button type="button" class="btn ${t==='dark'?'primary':''}" data-theme="dark">◉ Dark Professional</button></div></section>
        <section class="panel"><h3>เปลี่ยนรหัสผ่าน</h3><div id="password-form" class="stack" style="display:grid;gap:14px"><label class="form-field"><span class="field-title">รหัสผ่านปัจจุบัน <span class="req-star">*</span></span><input name="current_password" type="password" placeholder="กรอกรหัสผ่านที่ใช้งานอยู่ในปัจจุบัน…" autocomplete="current-password"></label><label class="form-field"><span class="field-title">รหัสผ่านใหม่ (12 ตัวขึ้นไป) <span class="req-star">*</span></span><input name="new_password" type="password" minlength="12" placeholder="ตั้งรหัสผ่านใหม่อย่างน้อย 12 ตัวอักษร…" autocomplete="new-password"></label><div class="form-actions" style="margin-top:16px;padding-top:14px;border-top:1px solid var(--line);display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px"><small class="muted">🔒 รหัสผ่านต้องมีความยาว 12 ตัวขึ้นไป</small><button type="button" id="save-password-btn" class="btn primary" style="font-weight:800;padding:0 18px">✓ บันทึกรหัสผ่านใหม่</button></div></div></section>
      </div>
      ${isAdmin?`<section class="panel" style="margin-bottom:18px">
        <div class="panel-head"><div><h3>✦ ตั้งค่า Gemini AI ช่วยค้นหาอัจฉริยะ</h3><small>ช่วยให้พิมพ์ค้นหาหรือสั่งเปิดหน้าต่างๆ ได้แม่นยำแม้พิมพ์สะกดผิด หรือพิมพ์คำใกล้เคียง</small></div><span id="ai-status-pill" class="pill ${aiCfg.enabled&&aiCfg.has_key?'green':'yellow'}">${aiCfg.enabled&&aiCfg.has_key?'✦ เปิดใช้งาน AI แล้ว':'ยังไม่ได้ตั้งค่า API Key'}</span></div>
        <div id="ai-config-form" class="stack" style="display:grid;gap:18px">
          <div class="form-grid">
            <div>
              <div class="field-label-row" style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px;flex-wrap:wrap;gap:6px">
                <label for="ai-key-input" style="margin:0">Gemini API Key</label>
                <div style="display:flex;align-items:center;gap:6px">
                  <div id="ai-key-badge" class="key-badge ${aiCfg.has_key?'saved':'empty'}">
                    <span class="key-badge-dot"></span>
                    <span class="key-badge-title">${aiCfg.has_key?'คีย์ปัจจุบัน:':'สถานะ:'}</span>
                    <code id="ai-masked-label">${aiCfg.has_key?esc(aiCfg.masked_key):'ยังไม่ได้ตั้งค่า'}</code>
                  </div>
                  ${aiCfg.has_key?`<button type="button" class="btn small danger clear-ai-key-btn" title="ลบ API Key ปัจจุบันออกจากระบบ" style="padding:2px 8px;min-height:24px;font-size:11px;font-weight:750">🗑️ ลบ Key ปัจจุบัน</button>`:''}
                </div>
              </div>
              <input id="ai-key-input" name="api_key" type="text" placeholder="${aiCfg.has_key?'เว้นว่างไว้หากไม่ต้องการเปลี่ยนคีย์เดิม':'วาง API Key ที่นี่ (เช่น AIzaSy...)'}" autocomplete="off" spellcheck="false">
            </div>
            <div>
              <label for="ai-model-select" style="margin-bottom:6px">รุ่นโมเดลหลัก (Gemini Model)</label>
              <select id="ai-model-select" name="model">
                ${aiModelList.map(([val,label])=>`<option value="${esc(val)}" ${aiCfg.model===val?'selected':''}>${esc(label)}</option>`).join('')}
              </select>
            </div>
          </div>
          <div class="ai-options-box">
            <label class="check-row"><input id="ai-enabled-check" type="checkbox" name="enabled" value="1" ${aiCfg.enabled||!aiCfg.has_key?'checked':''}> <span>เปิดใช้งานระบบ AI ช่วยค้นหาและแก้คำผิดอัตโนมัติบนแถบค้นหาด้านบน</span></label>
            <label class="check-row"><input id="ai-fallback-check" type="checkbox" name="auto_fallback" value="1" ${aiCfg.auto_fallback!==false?'checked':''}> <span>สลับไปใช้โมเดลสำรองอัตโนมัติ (Auto-Fallback) เมื่อโควต้าโมเดลหลักเต็ม</span></label>
          </div>
          <div class="form-actions" style="margin-top:10px">${aiCfg.has_key?`<button type="button" class="btn danger" id="clear-ai-key">ลบ API Key</button>`:''}<button type="button" id="save-ai-btn" class="btn primary">✦ บันทึกตั้งค่า Gemini AI</button></div>
        </div>
      </section>`:''}
      <section class="panel">
        <div class="panel-head">
          <div>
            <h3>🗄️ สำรองและจัดการฐานข้อมูล (Database Backup & Maintenance)</h3>
            <small>White Channel CRM V2.0 · PHP 8.4+ · SQLite3 Database (WAL Mode) · <code>storage/crm.sqlite</code></small>
          </div>
          <span class="pill green">SQLite ${esc(dbInfo?.sqlite_version||'3.x')}</span>
        </div>
        ${isAdmin && dbInfo ? `
          <div class="db-backup-grid">
            <div class="db-stat-box"><span>ขนาดฐานข้อมูล SQLite</span><strong id="db-size-label">${esc(fmtKB(dbInfo.db_bytes))}</strong></div>
            <div class="db-stat-box"><span>ข้อมูลในระบบทั้งหมด</span><strong>${num(dbInfo.total_records)} รายการ</strong></div>
            <div class="db-stat-box"><span>ไฟล์แนบในระบบ (Uploads)</span><strong>${num(dbInfo.uploads_count)} ไฟล์ (${esc(fmtKB(dbInfo.uploads_bytes))})</strong></div>
            <div class="db-stat-box">
              <span>สำรองข้อมูลผ่านเว็บล่าสุด</span>
              <strong id="db-last-bkp-label">${esc(dbInfo.last_backup_at?dateDisplay(dbInfo.last_backup_at):'ยังไม่เคย')}</strong>
              <span id="db-last-bkp-sub">${dbInfo.last_backup_format?`ไฟล์ .${esc(dbInfo.last_backup_format)}${dbInfo.last_backup_by?' · โดย '+esc(dbInfo.last_backup_by):''}`:'ยังไม่มีประวัติ'}</span>
            </div>
          </div>

          <div class="wcb-vault-box">
            <div class="wcb-vault-head">
              <div>
                <h4>🔐 สำรองข้อมูลแบบเข้ารหัสลับ (.wcb — Encrypted Full Backup)</h4>
                <p>แพ็กฐานข้อมูล <code>crm.sqlite</code> พร้อมไฟล์สลิป/รูปแนบทั้งหมดใน <code>storage/uploads/</code> เข้ารหัสด้วย Libsodium (<code>XChaCha20-Poly1305</code>) รองรับการกู้คืนผ่าน <code>scripts/restore.php</code> ได้ทันที</p>
              </div>
              <span class="pill ${dbInfo.sodium_loaded!==false?'green':'red'}">${dbInfo.sodium_loaded!==false?'✓ พร้อมเข้ารหัส Libsodium':'⚠ ไม่พบ PHP sodium'}</span>
            </div>

            <div class="form-grid">
              <label class="form-field">
                <span class="field-title">
                  <span>รหัสผ่านเข้ารหัสไฟล์สำรอง (อย่างน้อย 12 ตัวอักษร) <span class="req-star">*</span></span>
                  <span id="wcb-strength-pill" class="opt-tag">ขั้นต่ำ 12 ตัว</span>
                </span>
                <div class="pass-input-wrap">
                  <input id="wcb-pass" type="password" minlength="12" placeholder="ตั้งรหัสผ่านสำหรับล็อกไฟล์ .wcb (12 ตัวขึ้นไป)…" autocomplete="new-password">
                  <button type="button" class="pass-toggle-btn" id="wcb-toggle-pass">แสดง</button>
                </div>
              </label>

              <label class="form-field">
                <span class="field-title">
                  <span>ยืนยันรหัสผ่านเข้ารหัสอีกครั้ง <span class="req-star">*</span></span>
                  <span id="wcb-match-pill" class="opt-tag">รอตรวจสอบ</span>
                </span>
                <div class="pass-input-wrap">
                  <input id="wcb-pass-confirm" type="password" minlength="12" placeholder="พิมพ์รหัสผ่านเดิมซ้ำอีกครั้งเพื่อป้องกันพิมพ์ผิด…" autocomplete="new-password">
                </div>
              </label>
            </div>

            <div class="wcb-actions-bar">
              <div class="wcb-warning-text">
                <strong>⚠ สำคัญ:</strong> กรุณาจดจำรหัสผ่านนี้ไว้ให้แม่นยำ ระบบไม่บันทึกรหัสผ่านไว้บนเซิร์ฟเวอร์ หากลืมรหัสผ่านจะไม่สามารถถอดรหัสไฟล์ <code>.wcb</code> ได้
                <span id="wcb-last-meta">${dbInfo.last_wcb_backup_at?` · ล่าสุด: <strong>${esc(dateDisplay(dbInfo.last_wcb_backup_at))}</strong> (${esc(fmtKB(dbInfo.last_wcb_bytes||0))})`:''}</span>
              </div>
              <button type="button" class="btn primary" id="btn-backup-wcb" ${dbInfo.sodium_loaded===false?'disabled':''}>🔐 สร้างและดาวน์โหลดไฟล์สำรอง (.wcb)</button>
            </div>

            <details class="restore-guide-details">
              <summary>📖 ดูคำสั่งกู้คืนข้อมูล (Restore) จากไฟล์ .wcb ผ่าน Terminal</summary>
              <pre class="cli-code-block"># Windows PowerShell (ปิด Apache / Web Process ก่อนรันกู้คืน)
$env:CRM_BACKUP_PASSWORD="รหัสผ่านที่ตั้งไว้ตอนสำรองข้อมูล"
php scripts/restore.php C:\path\to\whitechannel-crm-backup.wcb --i-understand
Remove-Item Env:CRM_BACKUP_PASSWORD</pre>
            </details>
          </div>

          <div class="db-sub-actions-title">เครื่องมือสแนปช็อตด่วน (ไม่เข้ารหัส) และดูแลรักษาฐานข้อมูล</div>
          <div class="db-actions-row">
            <button type="button" class="btn primary" id="btn-settings-import">📥 นำเข้าข้อมูลสมาชิก (JSON / CSV)</button>
            <button type="button" class="btn" id="btn-backup-sqlite">⇩ ดาวน์โหลดเฉพาะฐานข้อมูล (.sqlite)</button>
            <button type="button" class="btn" id="btn-backup-full">⇩ ดาวน์โหลดชุดข้อมูล + ไฟล์แนบ (.tar)</button>
            <button type="button" class="btn ghost" id="btn-optimize-db">⚡ จัดระเบียบและบีบอัดฐานข้อมูล (VACUUM)</button>
          </div>
        ` : `<p class="secondary-note">ฐานข้อมูลเก็บอยู่ที่ <code>storage/crm.sqlite</code> เฉพาะผู้ดูแลระบบ (Admin) สามารถดาวน์โหลดไฟล์สำรองฐานข้อมูลผ่านหน้าเว็บได้โดยตรง</p>`}
      </section>`;

    // Wire Encrypted .wcb Backup form controls
    const wcbPassEl=$('#wcb-pass');
    const wcbConfirmEl=$('#wcb-pass-confirm');
    const wcbStrengthEl=$('#wcb-strength-pill');
    const wcbMatchEl=$('#wcb-match-pill');
    const updateWcbIndicators=()=>{
      if(!wcbPassEl||!wcbConfirmEl)return;
      const p=wcbPassEl.value;
      const c=wcbConfirmEl.value;
      if(wcbStrengthEl){
        if(!p.length){wcbStrengthEl.className='opt-tag';wcbStrengthEl.textContent='ขั้นต่ำ 12 ตัว';}
        else if(p.length<12){wcbStrengthEl.className='pill red';wcbStrengthEl.textContent=`สั้นเกินไป (${p.length}/12)`;}
        else if(p.length>=16 && /[A-Z]/.test(p) && /\d/.test(p)){wcbStrengthEl.className='pill green';wcbStrengthEl.textContent='ความปลอดภัยสูงมาก';}
        else{wcbStrengthEl.className='pill green';wcbStrengthEl.textContent=`พร้อมใช้งาน (${p.length} ตัว)`;}
      }
      if(wcbMatchEl){
        if(!c.length){wcbMatchEl.className='opt-tag';wcbMatchEl.textContent='รอตรวจสอบ';}
        else if(p===c){wcbMatchEl.className='pill green';wcbMatchEl.textContent='✓ รหัสผ่านตรงกัน';}
        else{wcbMatchEl.className='pill red';wcbMatchEl.textContent='✕ รหัสผ่านไม่ตรงกัน';}
      }
    };
    wcbPassEl?.addEventListener('input',updateWcbIndicators);
    wcbConfirmEl?.addEventListener('input',updateWcbIndicators);
    $('#wcb-toggle-pass')?.addEventListener('click',e=>{
      if(!wcbPassEl||!wcbConfirmEl)return;
      const show=wcbPassEl.type==='password';
      wcbPassEl.type=show?'text':'password';
      wcbConfirmEl.type=show?'text':'password';
      e.currentTarget.textContent=show?'ซ่อน':'แสดง';
    });
    $('#btn-backup-wcb')?.addEventListener('click',async e=>{
      const btnEl=e.currentTarget;
      const password=wcbPassEl?.value||'';
      const confirmPass=wcbConfirmEl?.value||'';
      if(password.length<12){
        toast('กรุณาตั้งรหัสผ่านเข้ารหัสไฟล์สำรองอย่างน้อย 12 ตัวอักษร',true);
        wcbPassEl?.focus();
        return;
      }
      if(password!==confirmPass){
        toast('รหัสผ่านทั้งสองช่องไม่ตรงกัน กรุณาตรวจสอบอีกครั้ง',true);
        wcbConfirmEl?.focus();
        return;
      }
      const origLabel=btnEl.textContent;
      btnEl.disabled=true;
      btnEl.textContent='⏳ กำลังสร้างสแนปช็อตและเข้ารหัสไฟล์ .wcb…';
      try{
        const url=new URL(location.pathname,location.href);
        url.searchParams.set('api','backup-encrypted');
        const res=await fetch(url,{
          method:'POST',
          credentials:'same-origin',
          headers:{'Content-Type':'application/json','X-CSRF-Token':csrf()},
          body:JSON.stringify({password}),
          cache:'no-store'
        });
        if(!res.ok){
          const errJson=await res.json().catch(()=>({error:`HTTP ${res.status}`}));
          throw new Error(errJson.error||`เกิดข้อผิดพลาด (HTTP ${res.status})`);
        }
        const blob=await res.blob();
        const headerName=res.headers.get('X-Backup-Filename');
        const stamp=new Date().toISOString().replace(/[-:T]/g,'').slice(0,14);
        const filename=headerName||`whitechannel-crm-backup-${stamp}.wcb`;
        const dlUrl=URL.createObjectURL(blob);
        const aTag=document.createElement('a');
        aTag.href=dlUrl;
        aTag.download=filename;
        document.body.appendChild(aTag);
        aTag.click();
        aTag.remove();
        setTimeout(()=>URL.revokeObjectURL(dlUrl),5000);

        if(wcbPassEl)wcbPassEl.value='';
        if(wcbConfirmEl)wcbConfirmEl.value='';
        updateWcbIndicators();
        toast(`เข้ารหัสและดาวน์โหลดไฟล์ ${filename} (${fmtKB(blob.size)}) เรียบร้อยแล้ว`);

        try{
          const fresh=await api('db-info');
          const lastLbl=$('#db-last-bkp-label');
          const lastSub=$('#db-last-bkp-sub');
          const wcbMeta=$('#wcb-last-meta');
          if(lastLbl&&fresh.last_backup_at)lastLbl.textContent=dateDisplay(fresh.last_backup_at);
          if(lastSub)lastSub.textContent=`ไฟล์ .${fresh.last_backup_format||'wcb'}${fresh.last_backup_by?' · โดย '+fresh.last_backup_by:''}`;
          if(wcbMeta&&fresh.last_wcb_backup_at)wcbMeta.innerHTML=` · ล่าสุด: <strong>${esc(dateDisplay(fresh.last_wcb_backup_at))}</strong> (${esc(fmtKB(fresh.last_wcb_bytes||blob.size))})`;
        }catch(_){}
      }catch(err){
        toast(err.message||'ไม่สามารถสร้างไฟล์สำรองข้อมูลเข้ารหัสได้',true);
      }finally{
        btnEl.disabled=false;
        btnEl.textContent=origLabel;
      }
    });
    $('#btn-settings-import')?.addEventListener('click',()=>openImportContactsModal());
    $('#btn-backup-sqlite')?.addEventListener('click',()=>{
      toast('กำลังสร้างสแนปช็อตฐานข้อมูล SQLite สำหรับดาวน์โหลด…');
      location.href=`?api=backup-download&format=sqlite&_csrf=${encodeURIComponent(csrf())}`;
    });
    $('#btn-backup-full')?.addEventListener('click',()=>{
      toast('กำลังรวบรวมฐานข้อมูลและไฟล์แนบทั้งหมด…');
      location.href=`?api=backup-download&format=archive&_csrf=${encodeURIComponent(csrf())}`;
    });
    $('#btn-optimize-db')?.addEventListener('click',async e=>{
      const btn=e.currentTarget;btn.disabled=true;
      try{
        const res=await api('db-optimize',{},'POST',{});
        const lbl=$('#db-size-label');if(lbl)lbl.textContent=fmtKB(res.db_bytes);
        toast(`จัดระเบียบข้อมูล ${num(res.rebuilt_records)} รายการ และบีบอัดฐานข้อมูลเรียบร้อย`);
      }catch(err){toast(err.message,true);}
      finally{btn.disabled=false;}
    });
    document.querySelectorAll('[data-theme]').forEach(b=>b.onclick=()=>{
      setTheme(b.dataset.theme);
      document.querySelectorAll('[data-theme]').forEach(btn=>btn.classList.toggle('primary',btn.dataset.theme===b.dataset.theme));
    });
    $('#save-password-btn')?.addEventListener('click',async()=>{
      const box=$('#password-form');
      const current_password=box.querySelector('[name="current_password"]').value;
      const new_password=box.querySelector('[name="new_password"]').value;
      try{await api('change-password',{},'POST',{current_password,new_password});box.querySelector('[name="current_password"]').value='';box.querySelector('[name="new_password"]').value='';toast('เปลี่ยนรหัสผ่านแล้ว');}catch(err){toast(err.message,true);}
    });
    const wireQuotaReset=()=>{
      $('#reset-ai-usage')?.addEventListener('click',async()=>{
        if(!confirm('รีเซ็ตตัวนับสถิติโควต้าในระบบเป็น 0 หรือไม่?'))return;
        try{const res=await api('ai-config',{},'POST',{reset_usage:true});$('#ai-quota-wrap').innerHTML=renderQuotaCard(res.usage,$('#ai-model-select')?.value||aiCfg.model);wireQuotaReset();toast('รีเซ็ตตัวนับโควต้าแล้ว');}catch(err){toast(err.message,true);}
      });
    };
    wireQuotaReset();
    $('#ai-model-select')?.addEventListener('change',e=>{
      aiCfg.model=e.target.value;
      const wrap=$('#ai-quota-wrap');
      if(wrap){wrap.innerHTML=renderQuotaCard(aiCfg.usage,aiCfg.model);wireQuotaReset();}
    });
    $('#save-ai-btn')?.addEventListener('click',async e=>{
      const btn=e.currentTarget;btn.disabled=true;
      const d={
        api_key:$('#ai-key-input')?.value||'',
        model:$('#ai-model-select')?.value||'gemini-3.5-flash-lite',
        enabled:!!$('#ai-enabled-check')?.checked,
        auto_fallback:!!$('#ai-fallback-check')?.checked
      };
      try{
        const res=await api('ai-config',{},'POST',d);
        aiCfg.usage=res.usage;aiCfg.model=res.model;
        toast('บันทึกการตั้งค่า Gemini AI เรียบร้อย');
        const pill=$('#ai-status-pill');
        if(pill){pill.className='pill '+(res.enabled&&res.has_key?'green':'yellow');pill.textContent=res.enabled&&res.has_key?'✦ เปิดใช้งาน AI แล้ว':'ยังไม่ได้ตั้งค่า API Key';}
        const keyBadge=$('#ai-key-badge');
        if(keyBadge){
          keyBadge.className='key-badge '+(res.has_key?'saved':'empty');
          const title=keyBadge.querySelector('.key-badge-title');
          if(title)title.textContent=res.has_key?'คีย์ปัจจุบัน:':'สถานะ:';
        }
        const maskedLbl=$('#ai-masked-label');
        if(maskedLbl)maskedLbl.textContent=res.has_key?res.masked_key:'ยังไม่ได้ตั้งค่า';
        const keyInput=$('#ai-key-input');
        if(keyInput){keyInput.value='';keyInput.placeholder=res.has_key?'เว้นว่างไว้หากไม่ต้องการเปลี่ยนคีย์เดิม':'วาง API Key ที่นี่ (เช่น AIzaSy...)';}
        const wrap=$('#ai-quota-wrap');
        if(wrap){wrap.innerHTML=renderQuotaCard(res.usage,res.model);wireQuotaReset();}
      }catch(err){toast(err.message,true);}
      finally{btn.disabled=false;}
    });
    const handleClearKey = async () => {
      if(!confirm('ยืนยันการลบ API Key ปัจจุบันออกจากระบบหรือไม่?')) return;
      try{await api('ai-config',{},'POST',{clear_key:true,enabled:false});toast('ลบ API Key เรียบร้อยแล้ว');render();}catch(err){toast(err.message,true);}
    };
    $('#clear-ai-key')?.addEventListener('click', handleClearKey);
    document.querySelectorAll('.clear-ai-key-btn').forEach(btn => btn.addEventListener('click', handleClearKey));
  }
  async function openAiConfigModal(){
    if(state.user?.role!=='admin')return;
    let aiCfg={enabled:false,has_key:false,masked_key:'',model:'gemini-3.5-flash-lite',auto_fallback:true,usage:{},can_edit:true};
    try{aiCfg=await api('ai-config');}catch(e){}
    if(!aiCfg.can_edit)return;
    const curUsage = aiCfg.usage?.all?.[aiCfg.model] || aiCfg.usage?.active;
    modal('✦ ตั้งค่า Gemini AI ช่วยค้นหาอัจฉริยะ',`<div id="modal-ai-form" class="stack" style="display:grid;gap:18px">
      <div class="ai-box"><div class="ai-box-head"><span>✦ AI Smart Search & Navigation</span><span>${aiCfg.enabled&&aiCfg.has_key?'เปิดใช้งานแล้ว':'ยังไม่ตั้งค่า'}</span></div><div class="ai-box-text">เมื่อเปิดใช้งาน ระบบจะใช้ Gemini ช่วยเดาคำค้นหาที่พิมพ์ผิด (เช่น พิมพ์ "บริจาก", "สมาชิค", "ส่งของ") แล้วพาไปยังหน้าที่ถูกต้องหรือเปิดข้อมูลให้ทันที${curUsage?`<br><strong style="color:var(--accent-text)">📊 โควต้าวันนี้ (${esc(aiCfg.model)}): ใช้ไป ${num(curUsage.rpd_used)} / ${num(curUsage.rpd_limit)} ครั้ง (คงเหลือ ${num(curUsage.rpd_remaining)} ครั้ง)</strong>`:''}</div></div>
      <div>
        <div class="field-label-row" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:6px">
          <label for="m-ai-key" style="margin:0">Gemini API Key</label>
          <div style="display:flex;align-items:center;gap:6px">
            <div class="key-badge ${aiCfg.has_key?'saved':'empty'}">
              <span class="key-badge-dot"></span>
              <span>${aiCfg.has_key?'คีย์ปัจจุบัน:':'สถานะ:'}</span>
              <code>${aiCfg.has_key?esc(aiCfg.masked_key):'ยังไม่ได้ตั้งค่า'}</code>
            </div>
            ${aiCfg.has_key?`<button type="button" class="btn small danger" id="m-clear-ai-key" style="padding:1px 8px;min-height:24px;font-size:11px;font-weight:750">🗑️ ลบ Key ปัจจุบัน</button>`:''}
          </div>
        </div>
        <input id="m-ai-key" name="api_key" type="text" placeholder="${aiCfg.has_key?'เว้นว่างไว้หากไม่ต้องการเปลี่ยนคีย์':'วาง API Key ที่นี่ (เช่น AIzaSy...)'}" autocomplete="off" spellcheck="false">
      </div>
      <div>
        <label for="m-ai-model" style="margin-bottom:6px">รุ่นโมเดลหลัก (Gemini Model)</label>
        <select id="m-ai-model" name="model">
          ${aiModelList.map(([val,label])=>`<option value="${esc(val)}" ${aiCfg.model===val?'selected':''}>${esc(label)}</option>`).join('')}
        </select>
      </div>
      <div class="ai-options-box" style="margin:4px 0 0">
        <label class="check-row"><input id="m-ai-enabled" type="checkbox" name="enabled" value="1" ${aiCfg.enabled||!aiCfg.has_key?'checked':''}> <span>เปิดใช้งาน AI ช่วยค้นหาบนแถบค้นหาด้านบน</span></label>
        <label class="check-row"><input id="m-ai-fallback" type="checkbox" name="auto_fallback" value="1" ${aiCfg.auto_fallback!==false?'checked':''}> <span>สลับโมเดลสำรองอัตโนมัติ (Auto-Fallback)</span></label>
      </div>
      <div class="form-actions" style="margin-top:10px"><button type="button" class="btn" id="cancel-modal">ยกเลิก</button><button type="button" id="m-save-ai" class="btn primary">✦ บันทึก API Key</button></div>
    </div>`);
    $('#cancel-modal').onclick=closeModal;
    $('#m-clear-ai-key')?.addEventListener('click', async () => {
      if(!confirm('ยืนยันการลบ API Key ปัจจุบันออกจากระบบหรือไม่?')) return;
      try {
        await api('ai-config', {}, 'POST', {clear_key: true, enabled: false});
        closeModal();
        toast('ลบ API Key เรียบร้อยแล้ว');
        if(state.module === 'settings') render();
      } catch(err) {
        toast(err.message, true);
      }
    });
    $('#m-save-ai').onclick=async()=>{
      const d={
        api_key:$('#m-ai-key')?.value||'',
        model:$('#m-ai-model')?.value||'gemini-3.5-flash-lite',
        enabled:!!$('#m-ai-enabled')?.checked,
        auto_fallback:!!$('#m-ai-fallback')?.checked
      };
      try{await api('ai-config',{},'POST',d);closeModal();toast('บันทึก Gemini API Key เรียบร้อย! ลองพิมพ์ค้นหาได้เลย');if(state.module==='settings')render();}catch(err){toast(err.message,true);}
    };
  }
  function setTheme(theme){const t=['premium','classic','dark'].includes(theme)?theme:'premium';localStorage.setItem('crm-theme',t);document.documentElement.dataset.theme=t;const labelEl=$('#profile-theme-label');if(labelEl){const names={premium:'Premium Navy',classic:'Classic Green',dark:'Dark Professional'};labelEl.textContent=(names[t]||t)+' (เปิดอยู่)';}}
  function wireGlobalSearch(){
    const input=$('#global-search'),box=$('#global-search-results'),aiBtn=$('#ai-search-btn');if(!input||!box)return;
    let timer,aiTimer;
    let lastSearch={q:'',items:[],fuzzyMods:[]};
    const hide=()=>box.classList.add('hidden');
    const localFuzzyModules=q=>{
      const norm=q.toLowerCase().trim();if(!norm)return[];
      const aliases={
        dashboard:['แดชบอร์ด','หน้าแรก','ภาพรวม','สรุป','home','dash','main'],
        reports:['รายงาน','สถิติ','ส่งออก','กราฟ','excel','csv','export','report'],
        contacts:['สมาชิก','ผู้บริจาค','ลูกค้า','คนบริจาค','รายชื่อ','เบอร์โทร','สมาชิค','ผู้บริจาก','contact','donor','member'],
        campaigns:['โครงการ','แคมเปญ','โปรเจค','โปรเจกต์','campaign','project'],
        categories:['หมวดหมู่','ประเภทโครงการ','หมวด','category'],
        donations:['บริจาค','รายการบริจาค','ยอดบริจาค','โอนเงิน','แจ้งโอน','ใบเสร็จ','บริจาก','ทำบุญ','donation','donate'],
        receivers:['ผู้รับแจ้งยอด','ช่องทาง','รับแจ้ง','receiver','channel'],
        hadeeya:['ฮาดียะห์','ฮาดียะ','ของที่ระลึก','ของขวัญ','ของแถม','สินค้า','hadeeya','gift'],
        stock_lots:['ล็อต','คลังสินค้า','สต็อก','สต๊อก','เช็คสต็อก','คลัง','stock','lot','warehouse'],
        inventory_moves:['เคลื่อนไหวสต็อก','ประวัติสต็อก','รับเข้า','จ่ายออก','ปรับสต็อก','inventory','move'],
        shipments:['จัดส่ง','ส่งของ','พัสดุ','เลขพัสดุ','รับคืน','ตีกลับ','ส่งพัสดุ','shipment','tracking','delivery'],
        delivery_companies:['บริษัทขนส่ง','ขนส่ง','ไปรษณีย์','แฟลช','เคอรี่','ขนส่งเอกชน','courier'],
        tasks:['งานติดตาม','ติดตาม','คอลเซ็นเตอร์','โทรติดตาม','งาน','callcenter','call center','task','follow'],
        feedback:['ความคิดเห็น','ข้อเสนอแนะ','ร้องเรียน','ติชม','คอมเมนต์','feedback','comment'],
        announcements:['ประกาศ','ข่าวสาร','แจ้งเตือน','announcement','news'],
        users:['ผู้ใช้งาน','ผู้ใช้','สิทธิ์','แอดมิน','พนักงาน','จัดการผู้ใช้','user','admin','role'],
        audit:['ประวัติการทำงาน','ประวัติ','ล็อก','ตรวจสอบ','audit','log','history'],
        settings:['ตั้งค่า','เปลี่ยนรหัส','รหัสผ่าน','เปลี่ยนสี','ธีม','ตั้งค่าส่วนตัว','ai','gemini','api key','setting','theme','password']
      };
      const editDist=(a,b)=>{
        const m=a.length,n=b.length;if(!m)return n;if(!n)return m;
        const dp=Array.from({length:m+1},()=>Array(n+1).fill(0));
        for(let i=0;i<=m;i++)dp[i][0]=i;for(let j=0;j<=n;j++)dp[0][j]=j;
        for(let i=1;i<=m;i++)for(let j=1;j<=n;j++)dp[i][j]=a[i-1]===b[j-1]?dp[i-1][j-1]:1+Math.min(dp[i-1][j],dp[i][j-1],dp[i-1][j-1]);
        return dp[m][n];
      };
      const scored=[];
      for(const [mod,words] of Object.entries(aliases)){
        if(mod!=='settings'&&!roleAllows(mod))continue;
        const label=labelFor(mod).toLowerCase();
        let best=99;
        if(label.includes(norm)||mod.includes(norm))best=0;
        for(const w of words){
          if(w.includes(norm)||norm.includes(w)){best=Math.min(best,0.5);continue;}
          const d=editDist(norm,w);
          const maxLen=Math.max(norm.length,w.length);
          if(maxLen>=3 && d<=Math.ceil(maxLen*0.38))best=Math.min(best,d);
        }
        if(best<=3)scored.push({module:mod,label:labelFor(mod),score:best});
      }
      scored.sort((a,b)=>a.score-b.score);
      return scored.slice(0,3);
    };
    const wireResultClicks=container=>{
      container.querySelectorAll('[data-qnav]').forEach(b=>b.addEventListener('click',()=>{
        const mod=b.dataset.qnav,act=b.dataset.qact||'navigate',kw=b.dataset.qkw||'';
        hide();input.value='';
        if(state.module!==mod)navigate(mod);
        if(act==='create')setTimeout(()=>openForm(mod),120);
        else if(kw&&state.modules[mod]){state.q=kw;state.page=1;render();}
      }));
      container.querySelectorAll('[data-sid]').forEach(b=>b.addEventListener('click',()=>{
        const mod=b.dataset.smod,id=b.dataset.sid;hide();
        if(state.module!==mod)navigate(mod);
        setTimeout(()=>viewRecord(mod,id),80);
      }));
      container.querySelector('#trigger-ai-search')?.addEventListener('click',e=>{
        e.stopPropagation();const q=input.value.trim();if(q)runAiSearch(q);else if(state.user?.role==='admin')openAiConfigModal();else input.focus();
      });
      container.querySelector('#open-ai-config')?.addEventListener('click',e=>{
        e.stopPropagation();hide();openAiConfigModal();
      });
    };
    const renderQuickNav=()=>{
      const quick=['contacts','donations','campaigns','shipments','tasks','hadeeya'].filter(m=>roleAllows(m));
      const aiConfigBtn=state.user?.role==='admin'?`<button type="button" class="btn small ghost" id="open-ai-config" style="padding:2px 7px;min-height:22px;font-size:10px;color:var(--accent-text)">⚙ ตั้งค่า AI</button>`:'';
      box.innerHTML=`<div class="top-search-head"><span>ทางลัดไปยังโมดูล</span>${aiConfigBtn}</div>`+quick.map(m=>`<button type="button" class="top-search-item" data-qnav="${esc(m)}"><span class="top-search-item-icon">${icons[m]||'•'}</span><div class="top-search-item-body"><div class="top-search-item-title">${esc(labelFor(m))}</div><div class="top-search-item-sub">เปิดหน้าจัดการ${esc(labelFor(m))}</div></div><span class="top-search-item-badge">โมดูล</span></button>`).join('');
      box.classList.remove('hidden');
      wireResultClicks(box);
    };
    const applyModuleRedirect=(top,explanation='')=>{
      hide();input.value='';input.blur();
      const targetMod=top.module;
      state.module=targetMod;
      state.page=1;
      state.q=(top.action==='filter'&&top.filter_keyword)?top.filter_keyword:'';
      state.status=top.status_filter||'';
      if(top.date_preset){
        const r=computeDatePreset(top.date_preset);
        state.datePreset=top.date_preset;state.dateFrom=r.from;state.dateTo=r.to;
      } else {
        state.datePreset='all';state.dateFrom='';state.dateTo='';
      }
      const u=new URL(location.href);u.searchParams.set('module',targetMod);history.pushState({},'',u);
      makeNav();closeSidebar();render();
      if(top.action==='create')setTimeout(()=>openForm(targetMod),140);
      toast(`✦ AI พาไปหน้า "${top.label}"${explanation?' · '+explanation:''}`);
    };
    const runAiSearch=async(q,autoNavigate=true)=>{
      let aiZone=$('#ai-search-zone',box);
      if(!aiZone){
        box.insertAdjacentHTML('afterbegin',`<div id="ai-search-zone"></div>`);
        aiZone=$('#ai-search-zone',box);
      }
      aiZone.innerHTML=`<div class="ai-box"><div class="ai-box-head"><span>✦ AI กำลังวิเคราะห์คำสั่งของคุณ…</span></div><div class="ai-box-text muted">กำลังวิเคราะห์ "${esc(q)}" เพื่อพาไปยังหน้าที่ต้องการทันที…</div></div>`;
      box.classList.remove('hidden');
      try{
        const ai=await api('ai-search',{},'POST',{q});
        if(autoNavigate){
          if(ai.primary_intent==='record' && ai.matched_records?.length){
            const rec=ai.matched_records[0];
            hide();input.value='';input.blur();
            if(state.module!==rec.module)navigate(rec.module);
            setTimeout(()=>viewRecord(rec.module,rec.id),100);
            toast(`✦ AI เปิดข้อมูล "${rec.title}" (${rec.module_label})`);
            return;
          }
          if(ai.recommended_modules?.length){
            applyModuleRedirect(ai.recommended_modules[0],ai.explanation||ai.corrected_query||q);
            return;
          }
          if(ai.matched_records?.length){
            const rec=ai.matched_records[0];
            hide();input.value='';input.blur();
            if(state.module!==rec.module)navigate(rec.module);
            setTimeout(()=>viewRecord(rec.module,rec.id),100);
            toast(`✦ AI เปิดข้อมูล "${rec.title}" (${rec.module_label})`);
            return;
          }
        }
        const uStat = ai.usage?.all?.[ai.used_model] || ai.usage?.active;
        const quotaBadge = uStat ? ` · โควต้าวันนี้เหลือ ${num(uStat.rpd_remaining)}/${num(uStat.rpd_limit)}` : '';
        let html=`<div class="ai-box"><div class="ai-box-head"><span>✦ AI (${esc(ai.used_model||'AI')}${esc(quotaBadge)})</span><span>เข้าใจว่า: "${esc(ai.corrected_query||q)}"</span></div><div class="ai-box-text">${esc(ai.explanation||'ผลการวิเคราะห์จาก AI')}</div></div>`;
        if(ai.recommended_modules?.length){
          html+=`<div class="top-search-head"><span>✦ หน้าที่ AI แนะนำให้ไป</span><span>คลิกเพื่อเปิดทันที</span></div>`+ai.recommended_modules.map(m=>`<button type="button" class="top-search-item" data-qnav="${esc(m.module)}" data-qact="${esc(m.action)}" data-qkw="${esc(m.filter_keyword||'')}"><span class="top-search-item-icon ai">${icons[m.module]||'✦'}</span><div class="top-search-item-body"><div class="top-search-item-title">${esc(m.action==='create'?'＋ เพิ่มข้อมูลใน: '+m.label:m.label)}</div><div class="top-search-item-sub">${esc(m.reason||'หน้าที่ตรงกับความต้องการของคุณ')}</div></div><span class="top-search-item-badge ai">✦ AI แนะนำ</span></button>`).join('');
        }
        if(ai.matched_records?.length){
          html+=`<div class="top-search-head"><span>✦ ข้อมูลที่ AI พบว่าใกล้เคียง</span></div>`+ai.matched_records.map(it=>`<button type="button" class="top-search-item" data-smod="${esc(it.module)}" data-sid="${esc(it.id)}"><span class="top-search-item-icon ai">${icons[it.module]||'•'}</span><div class="top-search-item-body"><div class="top-search-item-title">${esc(it.title)}</div><div class="top-search-item-sub">${esc(it.reason||it.subtitle||it.id)}</div></div><span class="top-search-item-badge ai">${esc(it.module_label)}</span></button>`).join('');
        }
        aiZone.innerHTML=html;
        wireResultClicks(aiZone);
      }catch(err){
        const fallbackMods=localFuzzyModules(q);
        if(autoNavigate && fallbackMods.length){
          applyModuleRedirect({module:fallbackMods[0].module,label:fallbackMods[0].label,action:'navigate'},'นำทางอัตโนมัติ');
          return;
        }
        aiZone.innerHTML=`<div class="ai-box"><div class="ai-box-head"><span>✦ ใช้ AI ช่วยค้นหา</span><button type="button" class="btn small" id="open-ai-config" style="min-height:24px;padding:2px 8px">ตั้งค่า API Key</button></div><div class="ai-box-text muted">${esc(err.message)}</div></div>`;
        wireResultClicks(aiZone);
      }
    };
    const runSearch=async q=>{
      try{
        const r=await api('search',{q});
        if(input.value.trim()!==q)return null;
        const fuzzyMods=localFuzzyModules(q);
        const items=Array.isArray(r.items)?r.items:[];
        lastSearch={q,items,fuzzyMods};
        let html=`<div id="ai-search-zone"><button type="button" class="ai-trigger-btn" id="trigger-ai-search">✦ ให้ AI วิเคราะห์ "${esc(q)}" แล้วพาไปหน้าที่ต้องการทันที</button></div>`;
        if(fuzzyMods.length){
          html+=`<div class="top-search-head"><span>หน้าที่ตรงหรือใกล้เคียง</span><span>คลิกเพื่อเปิดทันที</span></div>`+fuzzyMods.map(m=>`<button type="button" class="top-search-item" data-qnav="${esc(m.module)}"><span class="top-search-item-icon">${icons[m.module]||'•'}</span><div class="top-search-item-body"><div class="top-search-item-title">ไปที่หน้า ${esc(m.label)}</div><div class="top-search-item-sub">เปิดโมดูล${esc(m.label)}</div></div><span class="top-search-item-badge">เปิดหน้า</span></button>`).join('');
        }
        if(items.length){
          html+=`<div class="top-search-head"><span>ข้อมูลในระบบ (${num(items.length)})</span><span>กด Enter หรือคลิกเพื่อเปิด</span></div>`+items.map(it=>`<button type="button" class="top-search-item" data-smod="${esc(it.module)}" data-sid="${esc(it.id)}"><span class="top-search-item-icon">${icons[it.module]||'•'}</span><div class="top-search-item-body"><div class="top-search-item-title">${esc(it.title)}</div><div class="top-search-item-sub">${esc(it.subtitle||it.id)}</div></div><span class="top-search-item-badge">${esc(it.module_label)}</span></button>`).join('');
        }
        box.innerHTML=html;
        box.classList.remove('hidden');
        wireResultClicks(box);
        return lastSearch;
      }catch(e){hide();return null;}
    };
    const jumpToSearchResult=(mod,q,recordId='')=>{
      hide();input.value='';input.blur();
      state.module=mod;
      state.page=1;
      state.q=state.modules[mod]?q:'';
      state.status='';
      state.dateFrom='';state.dateTo='';state.datePreset='all';
      history.pushState({module:mod},'',`?module=${encodeURIComponent(mod)}`);
      makeNav();closeSidebar();render();
      if(recordId)setTimeout(()=>viewRecord(mod,recordId),100);
    };
    aiBtn?.addEventListener('click',e=>{
      e.stopPropagation();
      const q=input.value.trim();
      if(q)runAiSearch(q,true);
      else openAiConfigModal();
    });
    input.addEventListener('focus',()=>{const q=input.value.trim();if(!q)renderQuickNav();else runSearch(q);});
    input.addEventListener('input',()=>{
      clearTimeout(timer);clearTimeout(aiTimer);const q=input.value.trim();
      if(!q){lastSearch={q:'',items:[],fuzzyMods:[]};renderQuickNav();return;}
      timer=setTimeout(()=>runSearch(q),180);
    });
    input.addEventListener('keydown',async e=>{
      if(e.key==='Escape'){hide();input.blur();}
      else if(e.key==='Enter'){
        const q=input.value.trim();if(!q)return;
        e.preventDefault();
        clearTimeout(timer);clearTimeout(aiTimer);
        const res=(lastSearch.q===q)?lastSearch:(await runSearch(q));
        if(res?.items?.length===1){
          const rec=res.items[0];
          jumpToSearchResult(rec.module,q,rec.id);
          return;
        }
        if(res?.items?.length>1){
          const top=res.items[0];
          jumpToSearchResult(top.module,q);
          return;
        }
        if(res?.fuzzyMods?.length){
          const mod=res.fuzzyMods[0];
          jumpToSearchResult(mod.module,'');
          return;
        }
        await runAiSearch(q,true);
      }
    });
    document.addEventListener('click',e=>{if(!e.target.closest('#top-search'))hide();});
    window.addEventListener('keydown',e=>{
      if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='k'){e.preventDefault();input.focus();input.select();}
    });
  }
  function wireProfileMenu(){
    const btn=$('#profile-menu-btn'),drop=$('#profile-dropdown');
    if(!btn||!drop)return;

    const close=()=>{
      drop.classList.add('hidden');
      btn.classList.remove('active');
      btn.setAttribute('aria-expanded','false');
    };
    const toggle=()=>{
      const isHidden=drop.classList.contains('hidden');
      if(isHidden){
        drop.classList.remove('hidden');
        btn.classList.add('active');
        btn.setAttribute('aria-expanded','true');
      } else {
        close();
      }
    };

    btn.addEventListener('click',e=>{
      e.stopPropagation();
      toggle();
    });

    document.addEventListener('click',e=>{
      if(!e.target.closest('#profile-menu-wrap'))close();
    });

    window.addEventListener('keydown',e=>{
      if(e.key==='Escape'&&!drop.classList.contains('hidden')){
        close();
        btn.focus();
      }
    });

    drop.querySelectorAll('[data-pnav]').forEach(item=>{
      item.addEventListener('click',()=>{
        close();
        const mod=item.dataset.pnav;
        if(mod)navigate(mod);
      });
    });

    $('#top-theme-toggle')?.addEventListener('click',()=>{
      const themes=['premium','classic','dark'];
      const i=themes.indexOf(localStorage.getItem('crm-theme')||'premium');
      setTheme(themes[(i+1)%3]);
    });

    const doLogout=async()=>{
      try{
        await api('logout',{},'POST',{});
        location.href=location.pathname;
      }catch(e){
        toast(e.message,true);
      }
    };
    $('#top-logout-btn')?.addEventListener('click',doLogout);
  }
  async function init(){setTheme(localStorage.getItem('crm-theme')||'premium');if(document.body.dataset.screen!=='app'){authForms();return;}
    try{const r=await api('session');state.user=r.user;state.roles=r.roles;const s=await api('schema');state.modules=s.modules;}catch(e){toast(e.message,true);return;}
    const urlParams=new URLSearchParams(location.search);
    let requested=urlParams.get('module')||'dashboard';state.module=roleAllows(requested)?requested:'dashboard';
    if(state.module==='stock_lots'&&urlParams.get('campaign_id'))state.stockCampaignId=urlParams.get('campaign_id')||'';
    makeNav();wireGlobalSearch();wireProfileMenu();$('#logout-btn').onclick=async()=>{try{await api('logout',{},'POST',{});location.href=location.pathname;}catch(e){toast(e.message,true);}};
    $('#menu-open').onclick=()=>{$('#sidebar').classList.add('show');$('#overlay').classList.add('show');};$('#sidebar-close').onclick=closeSidebar;$('#overlay').onclick=closeSidebar;
    $('#modal-close').onclick=closeModal;$('#modal-backdrop').addEventListener('click',e=>{if(e.target.id==='modal-backdrop')closeModal();});
    $('#theme-toggle').onclick=()=>{const themes=['premium','classic','dark'];const i=themes.indexOf(localStorage.getItem('crm-theme')||'premium');setTheme(themes[(i+1)%3]);};
    document.addEventListener('click',e=>{
      const notifyBtn=e.target.closest('[data-ship-notify]');
      if(notifyBtn){
        e.preventDefault();
        openTrackingNotifyModal(notifyBtn.dataset.shipNotify);
      }
    });
    window.addEventListener('popstate',()=>{state.module=new URLSearchParams(location.search).get('module')||'dashboard';state.page=1;makeNav();render();});
    window.addEventListener('keydown',e=>{if(e.key==='Escape')closeModal();});
    await render();
    if(roleAllows('contacts',true)){
      const runAutoImportTick=async()=>{
        if(document.hidden || state.module==='wallboard')return;
        try{
          const r=await api('watch-import',{},'POST',{op:'tick'});
          if(r.processed_files>0){
            delete state.options.contacts;
            delete state.optionItems.contacts;
            toast(`📥 ดูดไฟล์อัตโนมัติ ${num(r.processed_files)} ไฟล์สำเร็จ (+${num(r.created||0)} ใหม่ · ↻ ${num(r.updated||0)} อัปเดต)`);
            const modalOpen=!$('#modal-backdrop')?.classList.contains('hidden');
            if(state.module==='contacts' && !modalOpen)render();
          }
        }catch(_){}
      };
      setTimeout(runAutoImportTick,3000);
      setInterval(runAutoImportTick,25000);
    }
    if('serviceWorker'in navigator){navigator.serviceWorker.getRegistrations().then(regs=>regs.forEach(r=>r.unregister())).catch(()=>{});}
  }
  init().catch(e=>console.error(e));
})();
