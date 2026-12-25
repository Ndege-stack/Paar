// Schedule only on a host that permits automated probes.
const url = new URL(process.argv[2]);
if (url.protocol !== 'https:' || url.username || url.password || url.search || url.hash) throw Error('Pass a public HTTPS health URL');
fetch(url,{redirect:'error',signal:AbortSignal.timeout(8000)})
    .then(async res=>{
        if (res.status!==200 || !res.headers.get('content-type')?.includes('application/json')) throw Error();
        const body=await res.json();
        if (body.status!=='ok'||body.db!=='ok') throw Error();
        console.log('PAAR available');
    }).catch(()=>{console.error('PAAR health check failed');process.exitCode=1});
