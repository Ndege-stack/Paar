const net=require('net'),assert=require('assert/strict'),exec=require('util').promisify(require('child_process').execFile);
module.exports=async(php,env,cwd)=>{
let received=0,content='';
const server=net.createServer(s=>{
let buf='',auth=0,body=false;
s.write('220 localhost SMTP\r\n');
s.on('data',chunk=>{
buf+=chunk;
while(buf.includes('\r\n')){
const i=buf.indexOf('\r\n'), line=buf.slice(0,i);buf=buf.slice(i+2);
let reply='250 OK';
if(body){if(line!=='.'){content+=line+'\n';continue;}body=false;received++;}
else if(auth===1){reply='334 UGFzc3dvcmQ6';auth=2;}
else if(auth===2){reply='235 Accepted';auth=0;}
else if(/^EHLO/.test(line))reply='250-localhost\r\n250 AUTH LOGIN';
else if(/^AUTH LOGIN/.test(line)){auth=1;reply='334 VXNlcm5hbWU6';}
else if(/^DATA/.test(line)){body=true;reply='354 proceed';}
else if(/^QUIT/.test(line)){s.end('221 bye\r\n');return;}
s.write(reply+'\r\n');
}
});
});
await new Promise(resolve=>server.listen(25971,'127.0.0.1',resolve));
try{
const opts={cwd,env:{...env,MAIL_HOST:'127.0.0.1',MAIL_PORT:'25971',MAIL_USERNAME:'sample',MAIL_PASSWORD:'sample',MAIL_FROM:'sender@example.org',MAIL_ENCRYPTION:''},windowsHide:true,timeout:15000};
const code=`require 'database.php'; db()->exec("UPDATE reminders SET reminder_time=NOW()-INTERVAL 1 MINUTE WHERE reminder_id=2");`;
await exec(php,['-r',code],opts);
for(let i=0;i<2;i++) await exec(php,['-r',`require "cron.php";`],opts);
assert.equal(received,1);
assert.doesNotMatch(content,/Dr\. Lee|Department:|Reason:|Dosage:/);
await exec(php,['-r',`require 'includes/security.php'; $admin=db()->query("SELECT * FROM users WHERE user_id=1")->fetch(); admin_code($admin,''); if(empty($_SESSION['challenge'])) exit(1);`],opts);
assert.equal(received,2);
assert.match(content,/Your code is [0-9]{6}/);
console.log('PASS admin verification email to local sink and generic reminder content');
console.log('PASS PHPMailer delivered once to local SMTP sink across two jobs');
}finally{server.close()}
};