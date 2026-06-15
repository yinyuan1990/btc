import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, timeout=30):
    print(f'>>> {cmd[:200]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    if out:
        try:
            print(out[:8000].encode('ascii', errors='replace').decode())
        except:
            print(out[:8000])
    if err and 'Warning' not in err:
        print(f'STDERR: {err[:1000]}')
    print()
    return out

DB = 'blockchain'

print('=== withdrawal_records table ===')
run(f'docker exec otc-mysql mysql -u root -proot {DB} -e "SHOW TABLES LIKE \'%withdraw%\'"')

print('=== withdrawal_records structure ===')
run(f'docker exec otc-mysql mysql -u root -proot {DB} -e "DESCRIBE withdrawal_records"')

print('=== All withdrawal records ===')
run(f'docker exec otc-mysql mysql -u root -proot {DB} -e "SELECT * FROM withdrawal_records ORDER BY id\\G"')

print('=== otc_merchants user 49 ===')
run(f'docker exec otc-mysql mysql -u root -proot {DB} -e "SELECT id, user_id, deposit_amount, contract_balance, contract_locked_balance, contract_available_balance FROM otc_merchants WHERE user_id=49\\G"')

print('=== deposit_records status for user 49 ===')
run(f'docker exec otc-mysql mysql -u root -proot {DB} -e "SELECT id, amount, status, chain_verified, confirmed_at FROM deposit_records WHERE user_id=49\\G"')

ssh.close()
print('Done!')
