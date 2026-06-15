import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, timeout=15):
    print(f'>>> {cmd[:180]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    try:
        if out: print(out[:5000])
    except:
        print(out[:5000].encode('ascii', errors='replace').decode())
    print()

# Check escrow_orders table columns
run("docker exec otc-mysql mysql -u root -proot blockchain -e \"DESCRIBE escrow_orders;\"")

# Check EscrowOrder status constants
run("docker exec otc-php grep 'STATUS_COMPLETED\\|STATUS_CANCELLED\\|const.*STATUS' /var/www/html/app/Models/Escrow/EscrowOrder.php | head -10")

ssh.close()
print('Done!')
