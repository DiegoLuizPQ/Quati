import {defineConfig} from '@playwright/test';
export default defineConfig({testDir:'tests/e2e',outputDir:'var/e2e-results',workers:1,reporter:'list',use:{baseURL:'https://localhost:18443',ignoreHTTPSErrors:true,headless:true},webServer:{command:'node tests/serve.mjs',url:'https://localhost:18443/saude',ignoreHTTPSErrors:true,timeout:30000,reuseExistingServer:false}});
