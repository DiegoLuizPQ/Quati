import {test as base,expect} from '@playwright/test';
import {spawnSync} from 'node:child_process';
export {expect,chromium} from '@playwright/test';

// Each scenario gets fresh attempt budgets in the guarded synthetic database.
// Limits still apply within the scenario; production settings are never changed.
export const test=base.extend({
 quatiAttemptBudget:[async({},use)=>{
  const reset=spawnSync('php',['tests/reset-scenario-limits.php'],{encoding:'utf8'});
  expect(reset.status,reset.stderr).toBe(0);
  await use();
 },{auto:true}],
});
