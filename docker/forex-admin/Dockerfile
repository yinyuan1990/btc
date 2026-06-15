FROM node:22 AS builder

WORKDIR /app
COPY forex-admin/package.json forex-admin/package-lock.json* ./

RUN npm install --legacy-peer-deps 2>/dev/null || npm install

RUN npm install vite@6 --save-dev --legacy-peer-deps 2>/dev/null || npm install vite@6 --save-dev

COPY forex-admin/ .

ARG VITE_API_BASE_URL=/admin-api/forex-admin
ENV VITE_API_BASE_URL=$VITE_API_BASE_URL

RUN npm run build

FROM nginx:1.24-alpine

COPY --from=builder /app/dist /usr/share/nginx/html
COPY docker/forex-admin/nginx.conf /etc/nginx/conf.d/default.conf

EXPOSE 80

CMD ["nginx", "-g", "daemon off;"]
