import paramiko
import json

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, timeout=15):
    print(f'>>> {cmd[:120]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    try:
        if out: print(out[:5000])
    except:
        print(out[:5000].encode('ascii', errors='replace').decode())
    if err: print(f'STDERR: {err[:1000]}')
    print()
    return out

# 1. Login to get token (check proper login field)
run("docker exec otc-php grep -A5 'function login' /var/www/html/app/Http/Controllers/Api/V1/LoginController.php | head -10")

# 2. Try login with account field
out = run("""curl -s -X POST http://127.0.0.1:8000/api/user/login -H 'Content-Type: application/json' -d '{"account":"15756695125","password":"a123456","type":1}'""")

# Try parse token
try:
    data = json.loads(out)
    if data.get('code') == 200 and data.get('data', {}).get('token'):
        token = data['data']['token']
        print(f'Got token: {token[:50]}...')
        
        # 3. Test upload with a dummy small image
        print('\n=== Testing upload ===')
        out2 = run(f"""docker exec otc-php php -r "
\\$ch = curl_init('http://127.0.0.1:80/api/escrow/upload/image');
\\$img = imagecreate(100, 100);
imagecolorallocate(\\$img, 255, 0, 0);
ob_start();
imagejpeg(\\$img);
\\$imgData = ob_get_clean();
\\$tmpFile = tempnam('/tmp', 'test') . '.jpg';
file_put_contents(\\$tmpFile, \\$imgData);

\\$postFields = ['file' => new CURLFile(\\$tmpFile, 'image/jpeg', 'test.jpg'), 'type' => 'kyc'];
curl_setopt(\\$ch, CURLOPT_POST, true);
curl_setopt(\\$ch, CURLOPT_POSTFIELDS, \\$postFields);
curl_setopt(\\$ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt(\\$ch, CURLOPT_HTTPHEADER, ['Authorization: Bearer {token}']);
\\$resp = curl_exec(\\$ch);
echo \\$resp;
unlink(\\$tmpFile);
"
""")
        
        try:
            upload_data = json.loads(out2)
            if upload_data.get('code') == 0 and upload_data.get('data', {}).get('url'):
                url = upload_data['data']['url']
                print(f'Upload URL: {url}')
                
                # 4. Test KYC submit
                print('\n=== Testing KYC submit ===')
                submit_data = json.dumps({
                    "realName": "test user",
                    "idCard": "110101199001011234",
                    "idCardFrontUrl": url,
                    "idCardBackUrl": url
                })
                out3 = run(f"""curl -s -X POST http://127.0.0.1:8000/api/escrow/user/kyc/submit -H 'Content-Type: application/json' -H 'Authorization: Bearer {token}' -d '{submit_data}'""")
                print(f'KYC submit response: {out3}')
            else:
                print(f'Upload failed: {out2}')
        except:
            print(f'Upload response: {out2}')
    else:
        print(f'Login failed: {out}')
        # Try with different password
        out = run("""curl -s -X POST http://127.0.0.1:8000/api/user/login -H 'Content-Type: application/json' -d '{"account":"15756695125","password":"123456","type":1}'""")
except Exception as e:
    print(f'Error: {e}')

# 5. Also check the log line count before and after
run("docker exec otc-php tail -5 /var/www/html/storage/logs/laravel.log")

ssh.close()
print('Done!')
