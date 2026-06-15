# ===== 构建阶段 =====
FROM node:22 AS builder

WORKDIR /app
COPY admin-frontend/package.json admin-frontend/package-lock.json* admin-frontend/yarn.lock* ./

RUN npm install --legacy-peer-deps 2>/dev/null || npm install

# Vite 7 的 rolldown 在 Docker 中有兼容问题，降级到 Vite 6
RUN npm install vite@6 --save-dev --legacy-peer-deps 2>/dev/null || npm install vite@6 --save-dev

COPY admin-frontend/ .

ARG VITE_API_BASE_URL=http://localhost:8000/admin-api
ENV VITE_API_BASE_URL=$VITE_API_BASE_URL

RUN npm run build

# ===== 运行阶段 =====
FROM nginx:1.24-alpine

COPY --from=builder /app/dist /usr/share/nginx/html
COPY docker/admin-frontend/nginx.conf /etc/nginx/conf.d/default.conf

EXPOSE 80

CMD ["nginx", "-g", "daemon off;"]
