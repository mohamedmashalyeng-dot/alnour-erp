// usage: node run.mjs [scenario-id ...]
import { main } from './lib.mjs';
import { scenarios as a } from './scenarios.mjs';
import { scenarios as b } from './scenarios-sales-inventory.mjs';
import { scenarios as c } from './scenarios-accounting-hr.mjs';
const scenarios = [...a, ...b, ...c];
await main(scenarios, process.argv.slice(2));
