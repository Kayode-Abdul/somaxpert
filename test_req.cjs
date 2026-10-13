const http = require('http');
console.log('Sending request...');
const req = http.request({
    host: '127.0.0.1',
    port: 8000,
    method: 'GET',
    path: '/'
}, (res) => {
    console.log('Got headers:', res.statusCode);
    res.on('data', (d) => console.log('data received', d.length));
    res.on('end', () => console.log('Ended'));
});
req.on('error', (e) => console.error(e));
req.end();
