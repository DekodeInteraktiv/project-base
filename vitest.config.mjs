/**
 * External dependencies
 */
import { defineConfig } from 'vitest/config';

export default defineConfig({
	test: {
		benchmark: {
			include: ['benchmarks/js/**/*.bench.{js,ts}'],
		},
	},
});
