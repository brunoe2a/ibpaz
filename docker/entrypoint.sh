#!/bin/sh
set -e

echo "🚀 Subindo o Sistema IBPaz..."

# O EasyPanel injeta as variaveis de ambiente; o .env so existe para o Laravel
# ter um arquivo para ler quando alguma variavel nao foi definida no painel.
if [ ! -f /var/www/html/.env ]; then
    echo "📄 Criando .env a partir do .env.example..."
    cp /var/www/html/.env.example /var/www/html/.env
fi

if [ -z "$APP_KEY" ]; then
    # Chave nova deixa ilegivel tudo que foi criptografado com a anterior, inclusive
    # os rostos do reconhecimento facial. Em producao e melhor nao subir.
    if [ "$APP_ENV" = "production" ]; then
        echo "❌ APP_KEY nao definida no ambiente. Defina no EasyPanel antes de subir."
        exit 1
    fi

    echo "🔑 APP_KEY nao definida no ambiente — gerando uma..."
    echo "   ⚠️  Defina APP_KEY no EasyPanel: sem isso, cada restart invalida"
    echo "      as sessoes e tudo que esta criptografado no banco."
    php artisan key:generate --force
fi

# O banco e externo (servico separado no EasyPanel) e pode subir depois da app.
echo "🗄️  Aguardando o banco de dados..."
for i in $(seq 1 30); do
    if php artisan db:monitor > /dev/null 2>&1; then
        break
    fi
    echo "⏳ Aguardando banco de dados ($i/30)..."
    sleep 1
done

echo "🗄️  Executando migrations..."
php artisan migrate --force

# As permissoes sao o catalogo do sistema: modulo novo = permissao nova, e o
# seeder e idempotente, entao roda em todo deploy.
echo "🔐 Sincronizando permissoes e papeis..."
php artisan db:seed --class=PermissionSeeder --force

echo "👤 Verificando usuario administrador..."
php artisan db:seed --class=AdminSeeder --force

# Congregacao sede, os 21 departamentos e os 14 setores — tambem idempotentes.
echo "⛪ Verificando dados base (sede, departamentos e setores)..."
php artisan db:seed --class=CongregacaoSeeder --force
php artisan db:seed --class=DepartamentoSeeder --force
php artisan db:seed --class=SetorSeeder --force
php artisan db:seed --class=FinanceiroSeeder --force

echo "⚡ Otimizando para producao..."
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

# Workers em execucao recarregam o codigo novo.
echo "🔄 Restart da fila (queue:restart)..."
php artisan queue:restart || true

echo "📱 Conferindo webhooks do WhatsApp..."
php artisan ibpaz:atualizar-webhooks-whatsapp || true

echo "🔗 Verificando link de storage..."
if [ ! -L public/storage ]; then
    php artisan storage:link --force
fi

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

mkdir -p /var/log/supervisor

echo "✅ Pronto. Iniciando nginx, php-fpm e o worker da fila..."

exec "$@"
