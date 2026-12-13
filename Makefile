.PHONY: up down test lint fresh

COMPOSE := docker compose

up:
	$(COMPOSE) up -d --build

down:
	$(COMPOSE) down

test:
	composer test

lint:
	composer lint
	composer analyse

fresh:
	$(COMPOSE) exec php-fpm php artisan migrate:fresh --seed
