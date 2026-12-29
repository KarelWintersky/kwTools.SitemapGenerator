#!/usr/bin/make
SHELL	 = /bin/bash

FILE_PHAR="$(PWD)/sitemapgenerator.phar"

PROJECT=kwsitemapgenerator
VAR_ROOT=$(DESTDIR)/usr/local/bin

help:
	@perl -e '$(HELP_ACTION)' $(MAKEFILE_LIST)

update:		##@build Update project from GIT
	@echo Updating project from GIT
	git pull

deps:		##@build Install composer dependencies
	@composer install --no-interaction

phar:		##@build Build PHAR via Docker (builder PHP 8.3, target runtime 8.2+)
	@./build_phar.sh

build_local:	##@build Cook v2.99 build (alias for `phar`)
	@$(MAKE) phar

install:	##@system Install sitemap generator to /usr/local/bin, required sudo
	@$(MAKE) phar
	@install -d $(VAR_ROOT)
	@install -m 0755 $(FILE_PHAR) $(VAR_ROOT)/sitemapgenerator
	@echo "Installed: $(VAR_ROOT)/sitemapgenerator"

build:		##@build Build unsigned DEB Package
	@echo 'Building project to DEB-package'
	dpkg-buildpackage -rfakeroot --build=binary --no-sign

build_unsigned: ##@build_unsigned Build unsigned DEB Package (alias for build)
	@$(MAKE) build

make_seeds:	##@test Generate test DB seeds and temp configs in .seeds/
	@php tests/seeds/build.php --config=make_seed.yaml

test_seeds:	##@test Run integration tests against .seeds/ configs
	@php vendor/bin/phpunit --group integration

clean_seeds:	##@test Remove .seeds/ artifacts and drop seed tables
	@php tests/seeds/clean.php

test:		##@test Run all tests except integration
	@php vendor/bin/phpunit --exclude-group integration
dchv:		##@development Append release
	@export DEBEMAIL="karel.wintersky@yandex.ru" && \
	export DEBFULLNAME="Karel Wintersky" && \
	echo "$(YELLOW)------------------ Previous version header: ------------------$(GREEN)" && \
	head -n 3 debian/changelog && \
	echo "$(YELLOW)--------------------------------------------------------------$(RESET)" && \
	read -p "Next version: " VERSION && \
	dch --controlmaint -v $$VERSION

dchr:		##@development Publish release
	@dch --controlmaint --release --distribution stable


# ------------------------------------------------
# Add the following 'help' target to your makefile, add help text after each target name starting with '\#\#'
# A category can be added with @category
GREEN  := $(shell tput -Txterm setaf 2)
YELLOW := $(shell tput -Txterm setaf 3)
WHITE  := $(shell tput -Txterm setaf 7)
RESET  := $(shell tput -Txterm sgr0)
HELP_ACTION = \
	%help; while(<>) { push @{$$help{$$2 // 'options'}}, [$$1, $$3] if /^([a-zA-Z\-_]+)\s*:.*\#\#(?:@([a-zA-Z\-]+))?\s(.*)$$/ }; \
	print "usage: make [target]\n\n"; for (sort keys %help) { print "${WHITE}$$_:${RESET}\n"; \
	for (@{$$help{$$_}}) { $$sep = " " x (32 - length $$_->[0]); print "  ${YELLOW}$$_->[0]${RESET}$$sep${GREEN}$$_->[1]${RESET}\n"; }; \
	print "\n"; }

# -eof-
