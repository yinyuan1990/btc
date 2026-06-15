import paramiko
ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, timeout=30):
    print(f'>>> {cmd[:200]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    result = out or err
    if result:
        for line in result.split('\n')[-40:]:
            try:
                print(line.encode('ascii', errors='replace').decode())
            except:
                print('[line]')
    else:
        print('[no output]')
    print()
    return out

# Step 1: Login via API to get a token
print('=== Step 1: Login via API ===')
token_result = run('''curl -s -X POST http://localhost:8000/api/user/login \
  -H "Content-Type: application/json" \
  -d '{"type":1,"account":"13593778823","password":"12345678"}' 2>&1''')
print()

# Step 2: Extract token and user id
print('=== Step 2: Parse login response ===')
run('''curl -s -X POST http://localhost:8000/api/user/login \
  -H "Content-Type: application/json" \
  -d '{"type":1,"account":"13593778823","password":"12345678"}' 2>&1 | python3 -c "
import sys, json
data = json.load(sys.stdin)
print('code:', data.get('code'))
print('message:', data.get('message'))
if data.get('data'):
    d = data['data']
    print('token:', d.get('token','')[:50] + '...' if d.get('token') else 'N/A')
    user = d.get('user', {})
    print('user fields:', list(user.keys()) if user else 'N/A')
    print('user id:', user.get('id'))
    print('user userId:', user.get('userId'))
    print('user phone:', user.get('phone'))
"''')

# Step 3: Test socket.io connection with auth
print('=== Step 3: Test socket.io connection ===')
run('''TOKEN=$(curl -s -X POST http://localhost:8000/api/user/login \
  -H "Content-Type: application/json" \
  -d '{"type":1,"account":"13593778823","password":"12345678"}' | python3 -c "import sys,json; print(json.load(sys.stdin).get('data',{}).get('token',''))")

echo "Token: ${TOKEN:0:30}..."

# Test the broadcasting auth endpoint
echo ""
echo "--- Testing broadcasting auth endpoint ---"
curl -s -X POST http://localhost:8000/api/broadcasting/auth \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -d '{"socket_id":"test123","channel_name":"private-user.47"}' 2>&1
''')

# Step 4: Check echo-server logs after test
print('\n=== Step 4: Echo-server logs after test ===')
run('docker logs otc-echo --tail 20 2>&1')

# Step 5: Check backend broadcast routes
print('=== Step 5: Check broadcast routes ===')
run('docker exec otc-php php /var/www/html/artisan route:list 2>/dev/null | grep -i broadcast')

# Step 6: Check BroadcastServiceProvider
print('=== Step 6: Check BroadcastServiceProvider ===')
run('docker exec otc-php cat /var/www/html/app/Providers/BroadcastServiceProvider.php 2>/dev/null')

# Step 7: Check channels.php
print('=== Step 7: Check channels.php ===')
run('docker exec otc-php cat /var/www/html/routes/channels.php 2>/dev/null')

ssh.close()
print('\nDone')
