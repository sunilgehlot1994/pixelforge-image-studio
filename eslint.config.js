import js from '@eslint/js';
import vue from 'eslint-plugin-vue';
import globals from 'globals';

export default [
    { ignores: ['public/build/**', 'node_modules/**', 'vendor/**', 'storage/**'] },
    js.configs.recommended,
    ...vue.configs['flat/essential'],
    {
        files: ['resources/js/Pages/**/*.vue'],
        rules: {
            // Inertia page names match the server's component names.
            'vue/multi-word-component-names': 'off',
        },
    },
    {
        files: ['resources/js/**/*.{js,vue}'],
        languageOptions: {
            ecmaVersion: 'latest',
            sourceType: 'module',
            globals: globals.browser,
        },
    },
    {
        files: ['tests/Frontend/**/*.js', '*.config.js'],
        languageOptions: {
            ecmaVersion: 'latest',
            sourceType: 'module',
            globals: globals.node,
        },
    },
];
