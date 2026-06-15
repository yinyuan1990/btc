import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

files = [
    'web-frontend/src/app/(main)/merchant/listing/page.tsx',
]
for rel in files:
    sftp.put(
        os.path.join(r'd:\soft\end\ZNHyue', rel),
        f'/www/otc/ZNHyue/{rel}'
    )
    print(f'Upload: {rel}')

cmd = 'cd /www/otc/ZNHyue && docker compose build web-frontend && docker compose up -d web-frontend'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=600)
stdout.read()
print('Done!')

sftp.close()
ssh.close()
