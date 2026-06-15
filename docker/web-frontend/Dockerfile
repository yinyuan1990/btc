# ===== 构建阶段 =====
FROM node:18-alpine AS builder

WORKDIR /app
COPY web-frontend/package.json web-frontend/package-lock.json* web-frontend/yarn.lock* ./

RUN npm install --legacy-peer-deps 2>/dev/null || npm install

COPY web-frontend/ .
RUN rm -f .env.local .env.development .env.development.local

# 构建时传入环境变量（给浏览器端用，NEXT_PUBLIC_ 前缀会被打入 JS bundle）
ARG NEXT_PUBLIC_API_URL=http://localhost:8000/api
ARG NEXT_PUBLIC_WEBSOCKET_HOST=localhost
ARG NEXT_PUBLIC_WEBSOCKET_PORT=6001
ARG NEXT_PUBLIC_WEBSOCKET_FORCE_TLS=false
ARG API_INTERNAL_URL=http://otc-nginx:80
ENV NEXT_PUBLIC_API_URL=$NEXT_PUBLIC_API_URL
ENV NEXT_PUBLIC_WEBSOCKET_HOST=$NEXT_PUBLIC_WEBSOCKET_HOST
ENV NEXT_PUBLIC_WEBSOCKET_PORT=$NEXT_PUBLIC_WEBSOCKET_PORT
ENV NEXT_PUBLIC_WEBSOCKET_FORCE_TLS=$NEXT_PUBLIC_WEBSOCKET_FORCE_TLS
ENV API_INTERNAL_URL=$API_INTERNAL_URL

RUN npm run build

# ===== 运行阶段 =====
FROM node:18-alpine AS runner

WORKDIR /app
ENV NODE_ENV=production
# Docker 内后端地址（用于服务端 rewrites 代理）
ENV API_INTERNAL_URL=http://otc-nginx:80

# 复制 standalone 产物
COPY --from=builder /app/.next/standalone ./
# 镜像里的新 chunk 放到 .next/static-fresh；启动时 cp -rn 到 volume 挂载的 .next/static，
# 不覆盖旧 chunk —— 让旧客户端引用的旧 hash 文件依然 200，避免 ChunkLoadError 黑屏。
COPY --from=builder /app/.next/static ./.next/static-fresh
COPY --from=builder /app/public ./public

EXPOSE 3000

# 启动前把镜像里的新 static 文件 merge 到 volume；
# 用 tar 管道：已存在的旧 chunk 文件会被相同内容覆盖（同名 hash 文件内容必然相同），
# 旧 hash 文件会被保留（不在新 tar 列表里），新 hash 文件被加入。
# 这样所有历史 chunk 都能持续访问，避免 ChunkLoadError 黑屏。
CMD ["sh", "-c", "mkdir -p /app/.next/static && (cd /app/.next/static-fresh && tar cf - .) | (cd /app/.next/static && tar xf -); node server.js"]
