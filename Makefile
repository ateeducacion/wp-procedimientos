# Use the version in package-lock.json and keep the original multisite option.
WP_ENV = npx @wordpress/env
APP_URL ?= $(PRC_URL)
SNIPPET_APP_CHECK = check-public check-provision check-skill-index test-js test-plugin-check

include vendor/ateeducacion/wp-snippet-app-kit/make/common.mk

# GNU Make reads the include again after a first install on a clean checkout.
vendor/ateeducacion/wp-snippet-app-kit/make/common.mk:
	composer install

up-info::
	@echo "  Aplicativo:       http://localhost:$(APP_PORT)/gestion-de-procedimientos/"
	@echo "  Portada pública:  http://localhost:$(APP_PORT)/procedimientos/"
	@echo "  Procedimientos:   http://localhost:$(APP_PORT)/wp-admin/edit.php?post_type=prc_procedure"
	@echo "  Solicitudes:      http://localhost:$(APP_PORT)/wp-admin/edit.php?post_type=prc_application"
	@echo "  Demo:             gestion | gestion2 | direccion | direccion2  (password)"

clean: check-docker ## Resetea los entornos (desarrollo y tests) y los vuelve a provisionar
	$(WP_ENV) reset development
	$(WP_ENV) reset tests
	@$(MAKE) provision

destroy: ## Destruye por completo los entornos de wp-env
	$(WP_ENV) destroy

logs: ## Muestra los logs del entorno
	$(WP_ENV) logs

shell: ## Abre una shell bash en el contenedor CLI
	$(WP_ENV) run cli bash

seed-demo: start-if-not-running ## Rehace los datos de demostración: usuarios, procedimientos y solicitudes
	@$(WP_ENV) run cli wp $(WP_URL) eval-file $(APP_MOUNT)/scripts/seed-demo.php

snippet-check: check-snippets ## Conserva el nombre histórico de check-snippets

test-browser: ## Comprueba en un navegador real los tres escalones de la confirmación, el menú «⋮» y la ayuda en diálogo
	npm run test:browser

test-js: ## Ejecuta los tests unitarios de los guiones de assets/js (Vitest)
	npm run test:js

profile: check-docker bundle ## Perfil de rendimiento con SPX (admite LABEL=... y RUNS=...)
	@$(WP_ENV) start --spx > /dev/null
	@$(MAKE) --no-print-directory sync-snippets > /dev/null
	@RUNS="$(RUNS)" node scripts/profile.mjs $(LABEL)

profile-compare: ## Compara dos perfiles guardados (A=... B=...)
	@node scripts/profile.mjs compare $(A) $(B)

check-public: ## Comprueba que no se filtra nada que no pueda ir a un repositorio público
	node scripts/check-public.mjs

check-provision: ## Comprueba que la provisión propaga los fallos obligatorios
	node scripts/check-provision.mjs
	node --test tests/tools/gallery.test.cjs

capturas: start-if-not-running ## Captura las pantallas en capturas/informe.html
	@npx playwright install chromium > /dev/null
	@ONLY="$(ONLY)" node scripts/capturas.mjs
	@echo "Informe: capturas/informe.html"

# The kit owns directories. The local index also has a mirror for Claude.
skills-sync: sync-skill-index

sync-skill-index:
	cp .agents/skills/README.md .claude/skills/README.md

check-skills: check-skill-index

check-skill-index:
	cmp .agents/skills/README.md .claude/skills/README.md

test-plugin-check: ## Prueba el veredicto de Plugin Check sin arrancar wp-env
	sh tests/shell/test-check-plugin-report.sh

# The temporary plugin is only for Plugin Check. See ADR-0001 and ADR-0002.
# Exclude the readme and external asset rules. Warnings must still fail.
# Plugin Check exhausted 256 MiB when tokenizing the full bundle in CI.
PLUGIN_CHECK_SLUG = prc-procedimientos
PLUGIN_CHECK_DIR = .prc-plugin-check

check-plugin: start-if-not-running bundle ## Pasa WordPress Plugin Check sobre el código de los snippets
	@$(WP_ENV) run cli wp $(WP_URL) plugin is-installed plugin-check || $(WP_ENV) run cli wp $(WP_URL) plugin install plugin-check
	@$(WP_ENV) run cli wp $(WP_URL) plugin is-active plugin-check || $(WP_ENV) run cli wp $(WP_URL) plugin activate plugin-check
	@set -e; \
	report=$$(mktemp); \
	trap 'rm -f "$$report"' EXIT; \
	mkdir $(PLUGIN_CHECK_DIR); \
	trap 'rm -f "$$report"; rm -rf $(PLUGIN_CHECK_DIR)' EXIT; \
	mkdir $(PLUGIN_CHECK_DIR)/$(PLUGIN_CHECK_SLUG); \
	cp snippets/*.php $(PLUGIN_CHECK_DIR)/$(PLUGIN_CHECK_SLUG)/; \
	php build/plugin-check-wrapper.php $(PLUGIN_CHECK_DIR)/$(PLUGIN_CHECK_SLUG)/$(PLUGIN_CHECK_SLUG).php; \
	$(WP_ENV) run cli sh -ec 'test ! -e wp-content/plugins/$(PLUGIN_CHECK_SLUG) && cp -R "$(APP_MOUNT)/$(PLUGIN_CHECK_DIR)/$(PLUGIN_CHECK_SLUG)" wp-content/plugins/'; \
	status=0; \
	$(WP_ENV) run cli wp $(WP_URL) --exec='ini_set( "memory_limit", "1024M" );' plugin check $(PLUGIN_CHECK_SLUG) \
		--exclude-checks=plugin_readme,offloading_files --format=ctrf > "$$report" || status=$$?; \
	$(WP_ENV) run cli rm -rf wp-content/plugins/$(PLUGIN_CHECK_SLUG); \
	php scripts/check-plugin-report.php "$$status" "$$report"

# Version comes from the CHANGELOG heading, never from the tag: the bundle is
# committed before tagging, so a tag-derived version could never match it.
# The '#' must be escaped: in a variable assignment make would treat it as a
# comment and swallow the rest of the $(shell ...) call.
PRC_VERSION = $(shell grep -m1 -o '^\#\# \[[0-9.]*\]' CHANGELOG.md | sed 's/[^0-9.]//g')

release: ## Etiqueta la versión del CHANGELOG y publica la release en GitHub
	@test -n "$(PRC_VERSION)" || { echo "Sin cabecera '## [X.Y.Z]' en CHANGELOG.md"; exit 1; }
	@git diff --quiet && git diff --cached --quiet || { echo "Árbol sucio: haz commit antes de publicar."; exit 1; }
	@$(MAKE) --no-print-directory bundle
	@git diff --quiet -- snippets/ || { echo "El bundle no estaba regenerado: haz commit de snippets/ y repite."; exit 1; }
	@grep -q "@version $(PRC_VERSION)" snippets/prc-procedimientos-app.bundle.php \
		|| { echo "El bundle no lleva la versión $(PRC_VERSION)."; exit 1; }
	@git rev-parse -q --verify "refs/tags/v$(PRC_VERSION)" >/dev/null \
		&& { echo "El tag v$(PRC_VERSION) ya existe: sube la versión en CHANGELOG.md."; exit 1; } || true
	@echo "Publicando v$(PRC_VERSION)..."
	@awk '/^## \[/{if (n++) exit} n' CHANGELOG.md | tail -n +2 > /tmp/prc-release-notes.md
	git tag -a "v$(PRC_VERSION)" -m "v$(PRC_VERSION)"
	git push origin "v$(PRC_VERSION)"
	gh release create "v$(PRC_VERSION)" --title "v$(PRC_VERSION)" --notes-file /tmp/prc-release-notes.md
	@echo "Publicada v$(PRC_VERSION). Los snippets se despliegan después en el sitio de destino con npm run snippets."

.PHONY: clean destroy logs shell seed-demo snippet-check test-browser test-js profile profile-compare check-public check-provision capturas sync-skill-index check-skill-index test-plugin-check check-plugin release
