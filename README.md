# VORTEX MAX — Painel Administrativo

Painel PHP + SQLite preparado para rodar em produção no **EasyPanel** (Docker) ou localmente com Docker.

## Deploy no EasyPanel (Produção)

1. Crie um novo serviço do tipo **App** no EasyPanel conectado a este repositório (`Carlosaugt7/VortexMax`).
2. Em **Build**, selecione **Dockerfile** (`Dockerfile` na raiz).
3. Em **Domains**, configure seu domínio com **HTTPS** ativado (ex.: `https://painel.seudominio.com`), apontando para a porta **`80`** do container.
4. Em **Environment Variables**, adicione obrigatoriamente a URL pública HTTPS do painel (necessária para o painel reconhecer HTTPS atrás do proxy do EasyPanel e gerar o `connection.json`):
   ```env
   EPPI_PANEL_URL=https://painel.seudominio.com
   ```
5. Em **Storage / Mounts**, crie **2 volumes persistentes** (obrigatório para não perder banco nem imagens em redeploys):
   - Mount Path: `/var/www/html/private`
   - Mount Path: `/var/www/html/uploads`
6. Faça o **Deploy**.

## Pós-Deploy e Conexão do APK

1. Acesse `https://painel.seudominio.com/setup.php` (primeira instalação) para criar sua conta de administrador.
   - *Obs.: se você migrar o arquivo `maxplay.sqlite` existente para o volume `/var/www/html/private`, acesse `/login.php` e **altere a senha padrão imediatamente** em **Minha conta**.*
2. No painel, vá em **Conexão do app** e baixe o arquivo `connection.json`.
3. No APK `VORTEX-MAX-2.3.34.apk` (via APK Editor / `apktool`), substitua o arquivo `assets/connection.json` pelo novo arquivo gerado e reassine o APK antes de publicar no Downloader.

## Prévia Local (Docker)

```bash
docker build -t vortex-max-panel .
docker run -d --name vortex-max-panel -p 8080:80 \
  -v "${PWD}/private:/var/www/html/private" \
  -v "${PWD}/uploads:/var/www/html/uploads" \
  vortex-max-panel
```

Acesse: `http://localhost:8080`
