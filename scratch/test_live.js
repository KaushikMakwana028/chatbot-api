const https = require('https');

// Test call_status or call_logs on live server
const data = JSON.stringify({ login: 'kaushik', password: 'password' }); // let's check login
console.log('Testing live server API...');
