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

build:		##@build Build project to DEB Package
	@echo 'Building project to DEB-package'
	export DEBFULLNAME="Karel Wintersky" && export DEBEMAIL="karel.wintersky@yandex.ru" && dpkg-buildpackage -rfakeroot --build=binary --sign-key=5B880AAEA75CA9F4AC7FB42281C5D6EECDF77864

build_unsigned: ##@build_unsigned Build unsigned DEB Package (for AJUR Repository)
	@echo 'Building DEB-package for AJUR Repository'
	dpkg-buildpackage -rfakeroot --build=binary --no-sign

build_seed:
	@echo Building SEED SQL file for tests

# ключ `--controlmaint` (сокр `-M`) в dch позволяет использовать для релизной подписи значение пол maintainer из debian/control (это может быть удобнее, чем указывать DEBEMAIL/DEBFULLNAME

dchv:		##@development Append release
	@export DEBEMAIL="karel.wintersky@yandex.ru" && \
	export DEBFULLNAME="Karel Wintersky" && \
	echo "$(YELLOW)------------------ Previous version header: ------------------$(GREEN)" && \
	head -n 3 debian/changelog && \
	echo "$(YELLOW)--------------------------------------------------------------$(RESET)" && \
	read -p "Next version: " VERSION && \
	dch -v $$VERSION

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
