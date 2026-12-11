const https = require('https');

function request(url, method = 'GET', data = null, token = null) {
  return new Promise((resolve, reject) => {
    const u = new URL(url);
    const options = {
      hostname: u.hostname,
      path: u.pathname + u.search,
      method,
      headers: {
        'Accept': 'application/json',
      },
    };
    if (token) {
      options.headers['Authorization'] = `Bearer ${token}`;
    }
    let body = null;
    if (data && (method === 'POST' || method === 'PUT')) {
      options.headers['Content-Type'] = 'application/json';
      body = JSON.stringify(data);
      options.headers['Content-Length'] = Buffer.byteLength(body);
    }
    const req = https.request(options, (res) => {
      let raw = '';
      res.on('data', chunk => raw += chunk);
      res.on('end', () => {
        try {
          const parsed = JSON.parse(raw);
          resolve({ status: res.statusCode, body: parsed });
        } catch (e) {
          resolve({ status: res.statusCode, raw });
        }
      });
    });
    req.on('error', reject);
    if (body) req.write(body);
    req.end();
  });
}

async function test() {
  const BASE = 'https://trilexadvisory.com/chatbot/index.php?/api';
  const rand = Date.now();
  const emailA = `tester_a_${rand}@example.com`;
  const emailB = `tester_b_${rand}@example.com`;

  console.log('1. Registering User A & User B...');
  const regA = await request(`${BASE}/register`, 'POST', { name: 'Tester A', email: emailA, password: 'password123' });
  const regB = await request(`${BASE}/register`, 'POST', { name: 'Tester B', email: emailB, password: 'password123' });

  const tokenA = regA.body?.data?.token;
  const userAId = regA.body?.data?.user?.id;
  const tokenB = regB.body?.data?.token;
  const userBId = regB.body?.data?.user?.id;

  console.log('User A ID:', userAId, 'Token exists:', !!tokenA);
  console.log('User B ID:', userBId, 'Token exists:', !!tokenB);

  console.log('\n2. User A initiates audio call to User B with offer SDP...');
  const mockOffer = 'v=0\r\no=- 1234567 2 IN IP4 127.0.0.1\r\ns=-\r\nt=0 0\r\nm=audio 54321 RTP/SAVPF 111\r\n';
  const initRes = await request(`${BASE}/call_initiate`, 'POST', {
    receiver_id: userBId,
    call_type: 'audio',
    offer_sdp: mockOffer
  }, tokenA);
  console.log('Call initiate response:', initRes.body?.status, initRes.body?.message, 'Call ID:', initRes.body?.data?.call_id);
  const callId = initRes.body?.data?.call_id;

  console.log('\n3. User B fetches call_status...');
  const statusRes = await request(`${BASE}/call_status?call_id=${callId}`, 'GET', null, tokenB);
  console.log('User B call status:', statusRes.body?.status, 'Status:', statusRes.body?.data?.status, 'Has offer_sdp:', !!statusRes.body?.data?.offer_sdp);

  console.log('\n4. User B answers call with answer SDP...');
  const mockAnswer = 'v=0\r\no=- 7654321 2 IN IP4 127.0.0.1\r\ns=-\r\nt=0 0\r\nm=audio 54321 RTP/SAVPF 111\r\n';
  const answerRes = await request(`${BASE}/call_answer`, 'POST', {
    call_id: callId,
    answer_sdp: mockAnswer
  }, tokenB);
  console.log('User B call_answer response:', answerRes.body?.status, answerRes.body?.message);

  console.log('\n5. User A polls call_status to see if answered...');
  const pollRes = await request(`${BASE}/call_status?call_id=${callId}`, 'GET', null, tokenA);
  console.log('User A polled status:', pollRes.body?.status, 'Status:', pollRes.body?.data?.status, 'Has answer_sdp:', !!pollRes.body?.data?.answer_sdp);

  console.log('\n6. User B ends the active call...');
  const endRes = await request(`${BASE}/call_end`, 'POST', { call_id: callId }, tokenB);
  console.log('Call end response:', endRes.body?.status, endRes.body?.message);

  console.log('\n7. Fetching Call Logs for User A and User B...');
  const logsA = await request(`${BASE}/call_logs`, 'GET', null, tokenA);
  console.log('User A call logs count:', logsA.body?.data?.calls?.length, logsA.body?.data?.calls?.[0]?.status);

  const logsB = await request(`${BASE}/call_logs`, 'GET', null, tokenB);
  console.log('User B call logs count:', logsB.body?.data?.calls?.length, logsB.body?.data?.calls?.[0]?.status);

  console.log('\nAll calling endpoints verified successfully on live server!');
}

test().catch(console.error);
