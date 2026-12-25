const fs=require('node:fs'), assert=require('node:assert/strict'), cp=require('node:child_process');
const dir=fs.mkdtempSync(require('node:path').join(require('node:os').tmpdir(),'paar-'));
const env={...process.env,PAAR_BACKUP_KEY:require('node:crypto').randomBytes(32).toString('hex')};
const run=(...args)=>cp.spawnSync(process.execPath,['bin/archive.cjs',...args],{env}).status;
try {
    assert.equal(run('seal','paar_db.sql',dir+'/sealed'),0);
    assert.equal(run('open',dir+'/sealed',dir+'/restored'),0);
    assert.deepEqual(fs.readFileSync(dir+'/restored'),fs.readFileSync('paar_db.sql'));
    fs.appendFileSync(dir+'/sealed','!');
    assert.notEqual(run('open',dir+'/sealed',dir+'/bad'),0);
    assert(!fs.existsSync(dir+'/bad'));
    console.log('PASS archive recovery and damaged archive rejection');
} finally {fs.rmSync(dir,{recursive:true,force:true})}
