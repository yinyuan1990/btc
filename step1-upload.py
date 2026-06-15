import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

sftp.put(r'd:\soft\end\ZNHyue\web-frontend\src\app\(main)\invite\page.tsx',
         '/www/otc/ZNHyue/web-frontend/src/app/(main)/invite/page.tsx')
print('invite page uploaded')

sftp.close()
ssh.close()
print('Done')
