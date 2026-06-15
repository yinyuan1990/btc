import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

cmds = [
    ("系统版本", "cat /etc/os-release | head -5"),
    ("内核版本", "uname -a"),
    ("CPU", "lscpu | grep -E 'Model name|Socket|Core|Thread|CPU\\(s\\)' | head -6"),
    ("内存", "free -h"),
    ("磁盘", "df -h /"),
    ("Docker版本", "docker --version 2>/dev/null || echo 'no docker'"),
    ("运行中容器", "docker ps --format 'table {{.Names}}\t{{.Status}}\t{{.Ports}}' 2>/dev/null"),
    ("IP地址", "hostname -I"),
]

for label, cmd in cmds:
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=10)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    print(f"=== {label} ===")
    print(out)
    print()

ssh.close()
