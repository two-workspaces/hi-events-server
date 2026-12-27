# The official Hi.Events all-in-one image (nginx, PHP, the Node page renderer, queue worker
# and scheduler), pinned to a release. The wrapper adds what Railway needs: the first
# administrator exists before the site opens and sign-up is closed; database upgrades run on
# start; uploads live on a volume; the visitor's address comes from Railway's edge; processes
# are sized from the plan's memory; and a page says what to fix instead of a crash loop.
FROM daveearley/hi.events-all-in-one:v2.2.0

USER root

RUN apk add --no-cache bash su-exec

COPY railway/ /usr/local/share/railway/
COPY railway/php.ini /usr/local/etc/php/conf.d/zzzz-railway.ini
COPY railway/fpm.conf /usr/local/etc/php-fpm.d/zzzz-railway.conf
COPY --chmod=0755 railway/railway-notice railway/railway-entrypoint /usr/local/bin/

# setup.php creates the first account the way upstream's sign-up does, and the start script
# replaces upstream's own. The build stops when a new version changes either: compare them
# before bumping.
RUN set -eux; \
	rm -f /usr/local/share/railway/railway-* /usr/local/share/railway/php.ini /usr/local/share/railway/fpm.conf; \
	bash -n /usr/local/bin/railway-entrypoint; \
	for f in /usr/local/share/railway/*.php; do php -l "$f"; done; \
	mkdir -p /app/backend/storage/app/public; \
	rm -rf /app/backend/public/storage; \
	{ \
		cat /startup.sh /etc/supervisord.conf /etc/nginx/nginx.conf; \
		cat /app/backend/app/Services/Application/Handlers/Account/CreateAccountHandler.php; \
		cat /app/backend/app/Services/Application/Handlers/Account/DTO/CreateAccountDTO.php; \
	} | sha256sum | tee /tmp/sum; \
	grep -q '^a1c18450ecd16986ff9f31af070f959cd2529aab61d60c7859380a9e42e965dc ' /tmp/sum; rm /tmp/sum

ENV HI_EVENTS_VERSION=2.2.0 \
	PHP_OPCACHE_ENABLE_CLI=0 \
	PHP_FPM_PM_CONTROL=ondemand \
	PHP_FPM_PM_MAX_REQUESTS=500

ENTRYPOINT ["railway-entrypoint"]
CMD []
