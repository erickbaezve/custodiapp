# Cabeceras para la app detrás del proxy (en docker/.env: RCC_CONFIAR_PROXY=1 para que la app tome la IP real del visitante; ver docs/HARDENING.md)
proxy_set_header Host $host;
proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
proxy_set_header X-Forwarded-Proto $scheme;
proxy_set_header X-Real-IP $remote_addr;
proxy_read_timeout 120s;
proxy_request_buffering off;
