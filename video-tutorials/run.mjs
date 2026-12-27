// usage: node run.mjs [scenario-id ...]
import { main } from './lib.mjs';
import { scenarios } from './scenarios.mjs';
await main(scenarios, process.argv.slice(2));
