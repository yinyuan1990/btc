#!/usr/bin/env python3
import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', 22, 'root', 'ojt574zk')

sftp = ssh.open_sftp()
sftp.put(r'd:\soft\end\ZNHyue\forex-test.html', '/www/otc/ZNHyue/blockchain-project/public/forex-test.html')
sftp.close()
ssh.close()
print('Done!')
