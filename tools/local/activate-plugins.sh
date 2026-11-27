#!/bin/bash

plugins=(
	# list plugins.
	safe-svg
	two-factor
)

for i in "${plugins[@]}"
do
	wp plugin activate $i --quiet;
done
