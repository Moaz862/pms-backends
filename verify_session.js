const BASE_URL = 'http://localhost:8000/api';
const EMAIL = 'admin@pms.com';
const PASSWORD = 'password'; // Assuming default password

async function verifySingleSession() {
    try {
        console.log('1. Logging in first time...');
        const login1 = await fetch(`${BASE_URL}/auth/login`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ email: EMAIL, password: PASSWORD })
        });
        const data1 = await login1.json();

        if (!data1.success) {
            console.error('Login 1 failed:', data1);
            return;
        }

        const token1 = data1.data.token;
        console.log('   Token 1 received:', token1.substring(0, 10) + '...');

        console.log('2. Logging in second time...');
        const login2 = await fetch(`${BASE_URL}/auth/login`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ email: EMAIL, password: PASSWORD })
        });
        const data2 = await login2.json();

        if (!data2.success) {
            console.error('Login 2 failed:', data2);
            return;
        }

        const token2 = data2.data.token;
        console.log('   Token 2 received:', token2.substring(0, 10) + '...');

        console.log('3. Verifying Token 1 (Should fail)...');
        const me1 = await fetch(`${BASE_URL}/auth/me`, {
            headers: { Authorization: `Bearer ${token1}` }
        });

        if (me1.status === 401) {
            console.log('   SUCCESS: Token 1 is invalid (401 Unauthorized).');
        } else {
            console.error('   FAILED: Token 1 is still valid! Status:', me1.status);
        }

        console.log('4. Verifying Token 2 (Should work)...');
        const me2 = await fetch(`${BASE_URL}/auth/me`, {
            headers: { Authorization: `Bearer ${token2}` }
        });

        if (me2.status === 200) {
            console.log('   SUCCESS: Token 2 is valid.');
        } else {
            console.error('   FAILED: Token 2 status:', me2.status);
        }

    } catch (error) {
        console.error('Test failed:', error.message);
    }
}

verifySingleSession();
