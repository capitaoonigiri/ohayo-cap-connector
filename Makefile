.PHONY: up setup down reset logs shell wp
up:        ## build and start db + wordpress
	docker compose up -d --build
setup:     ## install WordPress, WooCommerce and the Ohayo category (idempotent)
	docker compose --profile setup run --rm setup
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
