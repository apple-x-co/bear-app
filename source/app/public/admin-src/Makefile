NODE_VERSION ?= 26.12.0
NODE := nodebrew exec $(NODE_VERSION) --
NPM := $(NODE) npm

.PHONY: install build tailwindcss

install: node_modules

# JavaScript と SCSS を ../admin-dist にビルドする
build: node_modules
	$(NPM) run build

# Tailwind CSS を ../admin-dist/css/tailwind.css に出力する
tailwindcss: node_modules
	$(NPM) run tailwindcss

node_modules: package.json package-lock.json
	$(NPM) ci
	@touch $@
