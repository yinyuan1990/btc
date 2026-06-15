#!/bin/bash
cd /www/otc/ZNHyue
nohup bash -c 'docker compose build --no-cache web-frontend && docker compose up -d web-frontend && echo "FRONTEND_BUILD_DONE"' > /tmp/frontend-build.log 2>&1 &
echo "Build started in background. PID: $!"
echo "Monitor with: tail -f /tmp/frontend-build.log"
