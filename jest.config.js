const path = require('path');

/** @type {import('jest').Config} */
module.exports = {
	testMatch: ['<rootDir>/tests/js/**/*.test.ts'],
	testEnvironment: 'jsdom',
	transform: {
		'\\.[jt]sx?$': path.join(
			__dirname,
			'node_modules/babel-jest'
		),
	},
};
