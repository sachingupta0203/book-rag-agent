# Shortcuts for the Docker setup. Run `make help` to list them.
COMPOSE = docker compose
APP = $(COMPOSE) exec app

.PHONY: help setup key up down restart build logs ps shell artisan migrate fresh test ollama-up ollama-pull

help: ## Show these commands
	@grep -E '^[a-z-]+:.*##' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*## "}; {printf "  make %-12s %s\n", $$1, $$2}'

setup: ## First run: create .env, generate APP_KEY, build and start everything
	@test -f .env || cp .env.example .env
	@$(MAKE) key
	$(COMPOSE) up -d --build
	@echo "Open http://localhost:$$(grep -E '^APP_PORT=' .env | cut -d= -f2 || echo 8080)"

key: ## Put a new APP_KEY in .env if it has none
	@if grep -qE '^APP_KEY=.+' .env; then echo "APP_KEY already set"; else \
		KEY="base64:$$(openssl rand -base64 32)"; \
		sed -i.bak "s|^APP_KEY=.*|APP_KEY=$$KEY|" .env && rm -f .env.bak && echo "APP_KEY generated"; fi

up: ## Start (and rebuild if the code changed)
	$(COMPOSE) up -d --build

down: ## Stop everything (your data stays in Docker volumes)
	$(COMPOSE) down

restart: ## Restart app and worker after editing .env
	$(COMPOSE) up -d --force-recreate app worker

build: ## Rebuild images without starting
	$(COMPOSE) build

logs: ## Follow logs of all services
	$(COMPOSE) logs -f --tail=100

ps: ## Show service status
	$(COMPOSE) ps

shell: ## Open a shell in the app container
	$(APP) sh

artisan: ## Run an artisan command, e.g. make artisan c="book:list"
	$(APP) php artisan $(c)

migrate: ## Run new migrations
	$(APP) php artisan migrate --force

fresh: ## DELETE all books and questions and recreate the tables
	$(APP) php artisan migrate:fresh --force

test: ## Run the test suite inside Docker (uses the book_rag_test database)
	COMPOSER_DEV=1 $(COMPOSE) build app
	$(COMPOSE) run --rm --no-deps --entrypoint "" -e APP_ENV=testing app php artisan test
	$(COMPOSE) build app

ollama-up: ## Start the optional Ollama container
	$(COMPOSE) --profile ollama up -d ollama

ollama-pull: ## Download the default free models into Ollama
	$(COMPOSE) exec ollama ollama pull nomic-embed-text
	$(COMPOSE) exec ollama ollama pull llama3.1:8b
