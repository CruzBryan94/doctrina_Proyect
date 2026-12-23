const test = require('node:test');
const fs = require('node:fs');

async function runTests(source) {
    const check=(condition,label)=>{if(!condition)throw Error(label);};
    const scenarios=[];
    function fixture(cgft = false){
        const requests=[], alerts=[], timers=new Map(), handlers={}, documentHandlers={}, rowNodes={};
        let sequence=0;
        const cls=()=>({contains:()=>false,add(){},remove(){},toggle(){}});
        const node=()=>({classList:cls(),dataset:{},style:{},textContent:'',hidden:false,disabled:false});
        const row={dataset:{version:'7',url:'/manuals/1/activity'},isConnected:true,querySelector:s=>rowNodes[s]||null,querySelectorAll:s=>s==='.matrix-cell'?cells:s==='.completion-date'?cells.map(c=>c.date):[]};
        for(const s of ['.advance','.progress-track','.progress-track span','.progress-label','.row-activity','.manual-substate','.phase-days','.total-days','.timing-cell','.phase-alert','.research-alert','.manual-title'])rowNodes[s]=node();
        let progress=50;
        rowNodes['.progress-track'].getAttribute=()=> String(progress);rowNodes['.progress-track'].setAttribute=(name,value)=>{progress=value;};
        rowNodes['.phase-start']={value:'2026-01-01',defaultValue:'2026-01-01',validity:{valid:true},checkValidity(){return this.validity.valid;}};
        if(cgft) delete rowNodes['.advance'];
        const cells=(cgft?[1,2]:[1,2,3,4]).map(id=>{
            const cell={dataset:{saved:'0',date:'',activity:String(id)},classList:cls(),closest:s=>s==='tr'?row:null,querySelector:s=>({' .completion-toggle':null,'.completion-toggle':checkbox,'.completion-date':date,'.cell-state':state}[s]||null),querySelectorAll:()=>[]};
            const state=node();
            const control=(className,props)=>({...props,matches:s=>s.split(',').includes(className),closest:s=>s==='.matrix-cell'?cell:s==='tr'?row:null});
            const checkbox=control('.completion-toggle',{checked:false,disabled:false});
            const date=control('.completion-date',{value:'',disabled:true,validity:{valid:true},checkValidity(){return this.validity.valid;}});
            return Object.assign(cell,{checkbox,date,state});
        });
        const table={dataset:{phase:cgft?'cgft':'experimentation'},querySelectorAll:s=>s==='.completion-date'?cells.map(c=>c.date):s==='tr[data-manual]'?[row]:[],addEventListener:(s,f)=>handlers[s]=f};
        const document={getElementById:()=>table,querySelectorAll:()=>[],querySelector:()=>({content:'token'}),addEventListener:(s,f)=>documentHandlers[s]=f};
        const window={ArtemisDates:{sync(){},focus(){}},ArtemisAlerts:{error:m=>alerts.push(m),info(){}}};
        const saved=new Set();
        const fetch=async(url,options)=>{const p=JSON.parse(options.body);requests.push(p);
            if(p.action==='activity') { if(p.is_completed) saved.add(p.activity_id); else saved.delete(p.activity_id); }
            return {ok:true,json:async()=>({version:p.version+1,phase:cgft?'cgft':'experimentation',published:false,progress:cgft?saved.size*50:50,activity:'',timing:{},substate:null,activity_state:p.action==='activity'?{is_completed:p.is_completed,completation_date:p.completation_date}:null})};};
        const setTimer=(fn,ms)=>{const id=++sequence;timers.set(id,{fn,ms});return id;};
        const clearTimer=id=>timers.delete(id);
        new Function('document','window','location','URL','fetch','setTimeout','clearTimeout','AbortController',source)(document,window,{href:'https://test.example/manuals'},class{searchParams={get:()=>null}},fetch,setTimer,clearTimer,class{signal={};abort(){}});
        const fire=(type,target)=>handlers[type]({target});
        const mark=c=>{c.checkbox.checked=true;fire('input',c.checkbox);fire('change',c.checkbox);};
        const enter=(c,d,valid=true)=>{c.date.value=d;c.date.validity.valid=valid;fire('input',c.date);};
        const flush=()=>{for(const [id,t] of [...timers])if(t.ms===400){timers.delete(id);t.fn();}};
        const settle=async()=>{for(let i=0;i<100;i++)await Promise.resolve();};
        const clickStart=()=>handlers.click({target:{closest:s=>s==='tr[data-manual]'?row:s==='.save-start'?{}:null}});
        const blocked=type=>{let prevented=false;documentHandlers[type]({target:{closest:s=>s==='a[href]'?{getAttribute:()=>'/next'}:null},preventDefault(){prevented=true;}});return prevented;};
        return {cells,requests,alerts,row,mark,enter,flush,settle,fire,rowNodes,clickStart,blocked};
    }
    {
        const f=fixture();for(let i=0;i<4;i++){f.mark(f.cells[i]);f.enter(f.cells[i],`2026-03-0${i+1}`);}
        f.flush();await f.settle();
        check(f.requests.length===4,'Four input-only dates must persist');
        check(f.requests.every((p,i)=>p.activity_id===i+1&&p.version===7+i&&p.completation_date===`2026-03-0${i+1}`),'Sequential versions and dates');
        check(f.cells.every(c=>c.state.textContent==='Guardado'&&c.dataset.saved==='1'),'Saved only after response');
        for(const c of f.cells)f.fire('change',c.date);await f.settle();check(f.requests.length===4,'No duplicates after blur');
        scenarios.push('four input-only cells, sequential versions, no duplicate blur');
    }
    {
        const f=fixture(),c=f.cells[0];f.mark(c);f.enter(c,'2026-03-01');f.fire('change',c.date);f.flush();await f.settle();
        check(f.requests.length===1&&c.state.textContent==='Guardado','change saves immediately without duplicate timer');
        scenarios.push('change saves immediately, no duplicate timer');
    }
    {
        const f=fixture(),c=f.cells[0];f.mark(c);f.enter(c,'',false);f.flush();await f.settle();
        check(f.requests.length===0,'Invalid/incomplete date must not save');
        f.enter(c,'2026-03-02');f.enter(c,'2026-03-03');f.flush();await f.settle();
        check(f.requests.length===1&&f.requests[0].completation_date==='2026-03-03','Only last valid edit');
        scenarios.push('invalid and intermediate dates excluded');
    }
    {
        const f=fixture(),c=f.cells[0];f.mark(c);f.enter(c,'2026-03-01');c.checkbox.checked=false;f.fire('input',c.checkbox);f.fire('change',c.checkbox);f.flush();await f.settle();
        check(f.requests.length===0&&c.state.textContent==='Pendiente','Uncheck cancels pending timer');
        f.mark(c);f.enter(c,'2026-03-02');f.flush();await f.settle();c.checkbox.checked=false;f.fire('input',c.checkbox);f.fire('change',c.checkbox);await f.settle();
        check(f.requests.length===2&&!f.requests[1].is_completed&&f.requests[1].completation_date===null,'Saved activity can be unchecked');
        scenarios.push('cancel before save and undo after save');
    }
    {
        const f=fixture(),c=f.cells[0];f.rowNodes['.phase-start'].value='';f.rowNodes['.phase-start'].defaultValue='';f.mark(c);f.flush();await f.settle();
        check(!c.checkbox.checked&&f.requests.length===0,'Missing phase start remains blocked');
        scenarios.push('missing phase start blocked');
    }
    {
        const f=fixture(),c=f.cells[0];f.mark(c);f.enter(c,'2026-03-01');f.flush();f.fire('change',c.date);await f.settle();
        check(f.requests.length===1,'Duplicate change while request queued');
        f.enter(c,'2026-03-02');f.flush();f.enter(c,'2026-03-03');f.flush();await f.settle();
        check(f.requests.length===3&&c.dataset.date==='2026-03-03'&&c.state.textContent==='Guardado','New revisions preserved');
        scenarios.push('dedup during queue and latest revision wins');
    }
    {
        const f=fixture(true),start=f.rowNodes['.phase-start'];
        start.value='2026-02-01';
        check(f.blocked('click')&&f.blocked('submit'),'Unsaved start blocks navigation and forms');
        f.clickStart();
        check(Number(f.row.dataset.queued)===1&&f.blocked('submit'),'Queued start blocks forms');
        await f.settle();
        check(f.requests[0].action==='start'&&f.requests[0].started_on==='2026-02-01'&&Number(f.row.dataset.queued)===0,'Start saved without advance button');
        const [first,second]=f.cells;
        f.mark(first);
        check(first.state.textContent==='Fecha obligatoria'&&f.blocked('click'),'Missing date blocks navigation');
        first.checkbox.checked=false;f.fire('input',first.checkbox);f.fire('change',first.checkbox);
        check(!f.blocked('submit'),'Unchecking cancels incomplete edit');
        f.mark(first);f.enter(first,'2026-02-02');f.flush();await f.settle();
        f.mark(second);f.enter(second,'2026-02-03');f.flush();
        check(f.blocked('click')&&f.blocked('submit'),'In-flight save blocks actions');
        await f.settle();
        check(f.requests.length===3&&f.requests.every((p,i)=>p.version===7+i)&&
            f.requests[1].activity_id===1&&f.requests[1].completation_date==='2026-02-02'&&
            f.requests[2].activity_id===2&&f.requests[2].completation_date==='2026-02-03','CGFT patches use consecutive versions and dates');
        check(f.cells.every(c=>c.state.textContent==='Guardado'&&c.dataset.saved==='1')&&
            f.rowNodes['.progress-track'].getAttribute('aria-valuenow')==='100'&&
            Number(f.row.dataset.queued)===0&&!f.row.dataset.busy&&!f.blocked('click')&&!f.blocked('submit'),
            'CGFT reaches 100%, remains unpublished, and unlocks actions');
        scenarios.push('CGFT without advance saves start and both activities');
    }
    return scenarios;
}

test('matrix activity autosave regression scenarios', async () => {
    await runTests(fs.readFileSync(require.resolve('../../public/js/matrix.js'), 'utf8'));
});
