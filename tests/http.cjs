const assert=require('node:assert/strict');
module.exports=async run=>{
const root='http://127.0.0.1:18971/';
let cookie='',csrf='',sub='';
async function request(path,fields){
 const res=await fetch(root+path,{redirect:'manual',headers:{cookie},...(fields?{method:'POST',body:new URLSearchParams({csrf_token:csrf,submission:sub,...fields})}:{})});
 if(res.headers.has('set-cookie')) cookie=res.headers.get('set-cookie').split(';')[0];
 const body=await res.text();
 if(res.status>=400||/Fatal error|Warning:|Deprecated:/.test(body))throw Error(path+' '+res.status+' '+body.slice(-350));
 csrf=body.match(/name="csrf_token" value="([^"]+)/)?.[1]??csrf;
 sub=body.match(/name="submission" value="([^"]+)/)?.[1]??sub;
 return {body,status:res.status};
}
const sql=s=>run('-r','require "database.php"; echo db()->query('+JSON.stringify(s)+')->fetchColumn();');
async function login(user){
 cookie='';await request('login.php');assert.equal((await request('login.php',{email:user+'@example.org',password:'GoodTest9!'})).status,302);
}
assert.equal(run('-r',`putenv('SITE_URL=http://example.org/paar/');require 'database.php';echo SITE_URL;`),'https://example.org/paar');
assert.doesNotMatch((await request('index.php')).body,/Reminder engine uptime|Adherence rate across pilot/);
await login('admin');
for(const screen of ['dashboard','adherence','analytics','admin_accounts','add_patient','appointments','medications','patients','pending_approvals','audit_log','inbox','profile','notifications']){
 assert.equal((await request('admin/'+screen+'.php')).status,200,screen);
}
assert.match((await request('admin/patients.php?q=Patient')).body,/Patient/);
assert.match((await request('admin/export.php?type=patients')).body,/p@example.org/);
console.log('PASS administrator screens, search and CSV export');
const notify='admin/notifications.php', count=()=>+sql("SELECT COUNT(*) FROM notifications WHERE message='Test'");
for(const f of [{audience:'one',patient_id:'0'},{audience:'unknown'},{audience:'all'},{audience:'one',patient_id:'999'}]){
 await request(notify,{message:'Test',...f});assert.equal(count(),0);
}
const replay=sub;
await request(notify,{message:'Test',audience:'one',patient_id:'1'});assert.equal(count(),1);
await request(notify,{message:'Test',audience:'one',patient_id:'1',submission:replay});assert.equal(count(),1);
await request(notify);await request(notify,{message:'Test',audience:'all',confirm_all:'yes'});assert.equal(count(),3);
console.log('PASS recipient rejection, individual, replay and confirmed broadcast');
const a='admin/appointments.php';await request(a);
const ap={action:'create',patient_id:1,doctor_name:'Tester',department:'Care',appointment_date:'2031-02-30T12:00'};
assert.match((await request(a,ap)).body,/value="Tester"/);
assert.equal((await request(a,{...ap,appointment_date:'2031-02-20T12:00'})).status,302);
assert.equal(sql("SELECT COUNT(*) FROM appointments WHERE doctor_name='Tester'"),'1');
const m='admin/medications.php';await request(m);
const med={action:'assign',patient_id:1,medication_name:'Vitamin',dosage:'One',frequency:'weekly',start_date:'2031-02-30',end_date:'2031-03-20'};
assert.match((await request(m,med)).body,/value="Vitamin"/);
assert.equal((await request(m,{...med,start_date:'2031-02-20'})).status,302);
assert.equal(JSON.parse((await request('renew_session.php',{})).body).expires>0,true);
console.log('PASS invalid dates, preserved fields, successful scheduling and session renewal');
await login('p');
for(const screen of ['dashboard','medications','appointments','adherence_history','profile','notifications'])assert.equal((await request('patient/'+screen+'.php')).status,200,screen);
assert.equal((await request('patient/dashboard.php',{action:'check_schedule',patient_id:'2'})).status,302);
assert.equal(sql('SELECT COUNT(*) FROM job_progress'),'0');
assert.match((await request('patient/dashboard.php')).body,/Automatic reminders are unavailable/);
await request('patient/notifications.php',{action:'feedback',topic:'speed'});
assert.equal(sql("SELECT COUNT(*) FROM notifications WHERE user_id=1 AND message LIKE 'Product feedback%'"),'1');
assert.equal(JSON.parse((await request('health.php')).body).status,'ok');
console.log('PASS patient screens, feedback and schema health');
for(let i=0;i<3;i++){
 run('cron.php');
 assert.equal(+sql('SELECT attempts FROM reminders WHERE reminder_id=1'),i+1);
 assert.equal(+sql('SELECT attempts FROM reminders WHERE reminder_id=2'),0);
 run('cron.php');assert.equal(+sql('SELECT attempts FROM reminders WHERE reminder_id=1'),i+1);
 run('-r','require "database.php"; db()->exec("UPDATE reminders SET next_attempt_at=NOW() WHERE reminder_id=1");');
}
assert.equal(sql("SELECT sent_status FROM reminders WHERE reminder_id=1"),'failed');
assert.equal(+sql("SELECT COUNT(*) FROM notifications WHERE message LIKE 'Reminder: appointment%'"),1);
console.log('PASS visit timing, bounded retry, backoff and inbox deduplication');
run('bin/worker-health.php');
assert.doesNotMatch((await request('patient/dashboard.php')).body,/Automatic reminders are unavailable/);
assert.equal((await fetch(root+'cron.php')).status,403);
await login('admin');
await request(m); await request(m,{action:'stop',medication_id:'1'});
assert.equal(sql('SELECT COUNT(*) FROM medications WHERE stopped_at IS NOT NULL'),'1');
assert.equal(sql('SELECT COUNT(*) FROM adherence'),'1');
await request(a,{action:'cancel',appointment_id:'3'});
assert.equal(sql("SELECT status FROM appointments WHERE appointment_id=3"),'cancelled');
await request('admin/patient_detail.php?id=2',{action:'suspend_patient',patient_id:'2'});
assert.equal(sql('SELECT status FROM users WHERE user_id=3'),'suspended');
await login('p');
run('tests/security.php');
assert.equal((await request('patient/dashboard.php')).status,302);
console.log('PASS history retention, worker checks, password reset and session revocation');
 await require('./browser.cjs')(root);
};
