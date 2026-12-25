// Offline, bounded-size backup utility. Authenticate the entire file before writing plaintext.
const fs = require('node:fs');
const crypto = require('node:crypto');
const [, , action, input, output] = process.argv;
if (!['seal','open'].includes(action) || !output || !/^[a-f0-9]{64}$/i.test(process.env.PAAR_BACKUP_KEY || ''))
    throw Error('Usage: set PAAR_BACKUP_KEY to 32 random bytes in hex, then run archive.cjs seal|open input output');
const key = Buffer.from(process.env.PAAR_BACKUP_KEY, 'hex');
const size = fs.statSync(input).size;
if (!size || size > 256*1024*1024 + (action === 'open' ? 28 : 0)) throw Error('Invalid archive size');
const data = fs.readFileSync(input);
let result;
if (action === 'seal') {
    const iv = crypto.randomBytes(12);
    const cipher = crypto.createCipheriv('aes-256-gcm', key, iv);
    result = Buffer.concat([iv, cipher.update(data), cipher.final(), cipher.getAuthTag()]);
} else {
    if (size <= 28) throw Error('Invalid archive');
    const cipher = crypto.createDecipheriv('aes-256-gcm', key, data.subarray(0,12));
    cipher.setAuthTag(data.subarray(-16));
    result = Buffer.concat([cipher.update(data.subarray(12,-16)), cipher.final()]);
}
fs.writeFileSync(output, result, {flag:'wx', mode:0o600});
