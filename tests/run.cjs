const {spawn,execFileSync}=require('node:child_process');
const fs=require('node:fs');
const logs=fs.mkdtempSync(require('node:path').join(require('node:os').tmpdir(),'paar-logs-'));
const env={...process.env,LOG_PATH:logs,DB_NAME:'paar_test',DB_HOST:'127.0.0.1',DB_PORT:'33971',
    SITE_URL:'http://127.0.0.1:18971',ADMIN_EMAIL_OTP:'false',MAIL_HOST:'',MAIL_FROM:'test@example.org',MAIL_USERNAME:'',MAIL_PASSWORD:''};
const php=process.env.PHP_BIN || 'php';
const run=(...args)=>execFileSync(php,args,{env,encoding:'utf8'});
if (!env.DB_USER || !env.DB_PASS || require('fs').existsSync('config.local.php')) throw Error('Use an isolated checkout with test credentials');
(async()=>{
    run('tests/seed.php');
    console.log(run('tests/references.php'));
    console.log(run('tests/doses.php'));
    const server=spawn(php,['-S','127.0.0.1:18971'],{env,stdio:'inherit'});
    try {
        await new Promise(resolve=>setTimeout(resolve,800));
        if (server.exitCode!==null) throw Error('Test server failed to start');
        await require('./http.cjs')(run);
        await require('./smtp.cjs')(php,env,process.cwd());
    } finally {server.kill()}
})().catch(e=>{console.error(e.message);process.exitCode=1})
    .finally(()=>fs.rmSync(logs,{recursive:true,force:true}));
