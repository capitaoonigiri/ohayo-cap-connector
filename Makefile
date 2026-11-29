.PHONY: test test-api build verify-build up setup seed down reset logs shell wp
up:        ## build and start db + wordpress
	docker compose up -d --build
setup:     ## install WordPress, WooCommerce and the Ohayo category (idempotent)
	docker compose --profile setup run --rm setup
seed:      ## add mock WooCommerce products (idempotent; run after `make setup`)
	docker compose --profile setup run --rm --entrypoint bash setup /scripts/seed.sh
down:      ## stop containers, keep data
	docker compose down
reset:     ## stop and delete the database and WordPress volumes
	docker compose --profile setup down -v
logs:
	docker compose logs -f wordpress
shell:
	docker compose exec wordpress bash
wp:        ## usage: make wp ARGS="plugin list"
	docker compose exec wordpress wp --allow-root $(ARGS)
test:      ## run the plugin smoke tests inside the container
	docker compose exec -T wordpress wp --allow-root eval-file /tests/smoke.php
test-api:  ## HTTP checks for CORS, caching and read-only behaviour (needs make up + setup)
	tests/api.sh
build:     ## build the installable zip: dist/ohayo-cap-connector-<version>.zip (+ .sha256)
	scripts/build.sh
verify-build: ## check the zip: layout, checksum, PHP 8.2 lint of the archive, header as WordPress reads it (needs make up)
	scripts/verify-build.sh
