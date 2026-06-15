# Laravel定时任务循环运行脚本
# 每分钟执行一次 schedule:run

Write-Host "Laravel Schedule Runner Started" -ForegroundColor Green
Write-Host "Running schedule:run every minute..." -ForegroundColor Yellow
Write-Host "Press Ctrl+C to stop" -ForegroundColor Yellow
Write-Host ""

while ($true) {
    $timestamp = Get-Date -Format "yyyy-MM-dd HH:mm:ss"
    Write-Host "[$timestamp] Running schedule:run..." -ForegroundColor Cyan
    
    php artisan schedule:run
    
    Write-Host "[$timestamp] Completed. Waiting 60 seconds..." -ForegroundColor Gray
    Write-Host ""
    
    Start-Sleep -Seconds 60
}
