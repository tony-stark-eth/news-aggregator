#!/bin/sh
set -e

if [ "$1" = 'frankenphp' ] || [ "$1" = 'php' ] || [ "$1" = 'bin/console' ]; then

	if [ -z "$(ls -A 'vendor/' 2>/dev/null)" ]; then
		composer install --prefer-dist --no-progress --no-interaction
	fi

	# Display information about the current project
	# Or about an error in project initialization
	php bin/console -V

	if grep -q ^DATABASE_URL= .env; then
		echo 'Waiting for database to be ready...'
		ATTEMPTS_LEFT_TO_REACH_DATABASE=60
		until [ $ATTEMPTS_LEFT_TO_REACH_DATABASE -eq 0 ] || DATABASE_ERROR=$(php bin/console dbal:run-sql -q "SELECT 1" 2>&1); do
			if [ $? -eq 255 ]; then
				# If the Doctrine command exits with 255, an unrecoverable error occurred
				ATTEMPTS_LEFT_TO_REACH_DATABASE=0
				break
			fi
			sleep 1
			ATTEMPTS_LEFT_TO_REACH_DATABASE=$((ATTEMPTS_LEFT_TO_REACH_DATABASE - 1))
			echo "Still waiting for database to be ready... Or maybe the database is not reachable. $ATTEMPTS_LEFT_TO_REACH_DATABASE attempts left."
		done

		if [ $ATTEMPTS_LEFT_TO_REACH_DATABASE -eq 0 ]; then
			echo 'The database is not up or not reachable:'
			echo "$DATABASE_ERROR"
			exit 1
		else
			echo 'The database is now ready and reachable'
		fi

		if [ "$(find ./migrations -iname '*.php' -print -quit)" ]; then
			php bin/console doctrine:migrations:migrate --no-interaction --all-or-nothing
		fi
	fi

	# Create the queue tables once, here: the workers start when this container is healthy. Left to
	# auto-setup, the workers of a new installation all create the table at the same moment and one
	# of them fails on the duplicate.
	if [ "$1" = 'frankenphp' ]; then
		php bin/console messenger:setup-transports --no-interaction
	fi

	# Bring the search index up to date (Loupe data lives in a Docker volume, lost on rebuild).
	# Runs in the background so the web server does not wait for it: unchanged articles are
	# skipped within seconds, but building an empty index takes minutes for a large database.
	# Loupe keeps its vocabulary in memory while indexing, so a full build needs more than the
	# default 128M limit (about 250M for 16k articles with full text).
	if [ "$1" = 'frankenphp' ]; then
		echo 'Updating search index in the background...'
		(php -d memory_limit=512M bin/console app:search-reindex --no-debug 2>&1 || echo 'Search reindex failed (non-fatal)') &
	fi

	echo 'PHP app ready!'
fi

exec docker-php-entrypoint "$@"
