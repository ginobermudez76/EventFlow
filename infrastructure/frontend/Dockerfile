# syntax=docker/dockerfile:1

# ==============================================================================
# Etapa 1: spa-builder — Compilación de la SPA React + TypeScript con Vite
# ==============================================================================
FROM node:22-alpine AS spa-builder

WORKDIR /app

COPY package.json ./
RUN npm install --no-audit --no-fund

COPY . .

ARG VITE_API_URL=/api/v1
ENV VITE_API_URL=${VITE_API_URL}

RUN npm run build

# ==============================================================================
# Etapa 2 (por defecto): runtime — Servidor HTTP Nginx minimalista sin root
# ==============================================================================
FROM nginx:1.27-alpine AS runtime

RUN addgroup -g 10001 -S appgroup \
    && adduser -u 10001 -S -D -G appgroup -h /usr/share/nginx/html -s /sbin/nologin appuser \
    && rm -rf /etc/nginx/conf.d/* /usr/share/nginx/html/*

COPY --from=spa-builder /app/dist /usr/share/nginx/html

COPY <<'EOF' /etc/nginx/nginx.conf
worker_processes auto;
pid /tmp/nginx.pid;
error_log /dev/stderr warn;

events {
    worker_connections 1024;
}

http {
    include /etc/nginx/mime.types;
    default_type application/octet-stream;

    client_body_temp_path /tmp/client_temp;
    proxy_temp_path /tmp/proxy_temp;
    fastcgi_temp_path /tmp/fastcgi_temp;
    uwsgi_temp_path /tmp/uwsgi_temp;
    scgi_temp_path /tmp/scgi_temp;

    access_log /dev/stdout;
    sendfile on;
    tcp_nopush on;
    keepalive_timeout 65;
    server_tokens off;
    client_max_body_size 10m;

    gzip on;
    gzip_types text/plain text/css application/json application/javascript text/xml application/xml image/svg+xml;

    server {
        listen 8080;
        server_name _;

        root /usr/share/nginx/html;
        index index.html;

        add_header X-Content-Type-Options "nosniff" always;
        add_header X-Frame-Options "SAMEORIGIN" always;
        add_header Referrer-Policy "strict-origin-when-cross-origin" always;

        resolver 127.0.0.11 valid=10s ipv6=off;

        location ~ ^/(api(?:/|$)|up$) {
            set $backend_upstream backend:9000;
            include fastcgi_params;
            fastcgi_pass $backend_upstream;
            fastcgi_param SCRIPT_FILENAME /var/www/html/public/index.php;
            fastcgi_param SCRIPT_NAME /index.php;
            fastcgi_param DOCUMENT_ROOT /var/www/html/public;
            fastcgi_param REQUEST_URI $request_uri;
            fastcgi_param QUERY_STRING $query_string;
            fastcgi_param HTTP_AUTHORIZATION $http_authorization;
            fastcgi_read_timeout 60s;
            fastcgi_buffer_size 16k;
            fastcgi_buffers 4 16k;
        }

        location / {
            try_files $uri $uri/ /index.html;
        }
    }
}
EOF

RUN chown -R root:appgroup /usr/share/nginx/html /etc/nginx/nginx.conf \
    && chmod 0644 /etc/nginx/nginx.conf \
    && chmod -R u=rwX,g=rX,o=rX /usr/share/nginx/html

USER appuser

EXPOSE 8080

CMD ["nginx", "-g", "daemon off;"]
