import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

LOCAL = '/Users/chengyuan/btc/ZNHyue'
REMOTE = '/www/otc/ZNHyue'

files = [
    'admin-frontend/src/pages/Finance/FundFlow.tsx',
    'admin-frontend/src/pages/Finance/ProfitList.tsx',
    'admin-frontend/src/pages/Finance/GaCommission.tsx',
    'admin-frontend/src/pages/ForexPlatform/Reconciliation.tsx',
    'admin-frontend/src/pages/ForexPlatform/List.tsx',
    'admin-frontend/src/pages/Order/List.tsx',
    'admin-frontend/src/pages/Order/TransferFailures.tsx',
    'admin-frontend/src/pages/DepositAudit/DepositRecords.tsx',
    'admin-frontend/src/pages/DepositAudit/WithdrawalRecords.tsx',
    'admin-frontend/src/pages/KYC/Pending.tsx',
    'admin-frontend/src/pages/Withdraw/List.tsx',
    'admin-frontend/src/pages/Log/List.tsx',
    'admin-frontend/src/pages/BMember/AccountList.tsx',
    'admin-frontend/src/pages/BMember/WithdrawalList.tsx',
    'admin-frontend/src/pages/BMember/DepositList.tsx',
    'admin-frontend/src/pages/BMerchant/List.tsx',
    'admin-frontend/src/pages/Arbitration/List.tsx',
    'admin-frontend/src/pages/CryptoWithdraw/List.tsx',
    'admin-frontend/src/pages/Contract/Transactions.tsx',
    'admin-frontend/src/pages/Contract/AssetAudit.tsx',
    'admin-frontend/src/pages/Agent/WithdrawalReview.tsx',
    'admin-frontend/src/pages/Agent/List.tsx',
    'admin-frontend/src/pages/PaymentAccount/List.tsx',
    'admin-frontend/src/pages/Config/History.tsx',
    'admin-frontend/src/pages/Proof/Review.tsx',
]

print('=== Upload admin-frontend files ===')
for fpath in files:
    sftp.put(os.path.join(LOCAL, fpath), REMOTE + '/' + fpath)
    print('  Up: ' + fpath)

def run(cmd, timeout=120):
    print(f'>>> {cmd[:200]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    if out:
        print(out[-2000:])
    if err and 'Warning' not in err and 'obsolete' not in err:
        print(f'STDERR: {err[-500:]}')

print('\n=== Rebuild admin-frontend ===')
run(f'cd {REMOTE} && docker compose up -d --build admin-frontend', timeout=180)

sftp.close()
ssh.close()
print('Done!')
