import test from "node:test";
import assert from "node:assert/strict";
import { findBanned } from "./check-no-dashes.mjs";

const em = String.fromCharCode(0x2014);
const en = String.fromCharCode(0x2013);
const amp = String.fromCharCode(38);

test("detecte le tiret cadratin", () => {
  assert.equal(findBanned(`a ${em} b`).length, 1);
});

test("detecte le tiret demi-cadratin", () => {
  assert.equal(findBanned(`a ${en} b`).length, 1);
});

test("laisse les traits d'union", () => {
  assert.equal(findBanned("a - b ------ c").length, 0);
});

test("detecte les entites HTML", () => {
  assert.equal(findBanned(`a ${amp}mdash; b`).length, 1);
  assert.equal(findBanned(`a ${amp}ndash; b`).length, 1);
});
