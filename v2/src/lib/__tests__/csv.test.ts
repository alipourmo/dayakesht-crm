import { test } from "node:test";
import assert from "node:assert/strict";
import { parseCsv, buildCsv, headerMap, cellAt, isEmptyRow } from "../csv.ts";

test("parseCsv: ردیف ساده با کاما", () => {
  assert.deepEqual(parseCsv("a,b,c\n1,2,3"), [
    ["a", "b", "c"],
    ["1", "2", "3"],
  ]);
});

test("parseCsv: کامای داخل گیومه + گیومه دوتایی", () => {
  assert.deepEqual(parseCsv('"a,1","he said ""hi"""\nx,y'), [
    ["a,1", 'he said "hi"'],
    ["x", "y"],
  ]);
});

test("parseCsv: newline داخل گیومه", () => {
  assert.deepEqual(parseCsv('"line1\nline2",b\r\n1,2'), [
    ["line1\nline2", "b"],
    ["1", "2"],
  ]);
});

test("parseCsv: BOM و CRLF و خط انتهایی خالی", () => {
  const rows = parseCsv("\uFEFFکد,نام\r\nF1,کود\r\n");
  assert.deepEqual(rows, [
    ["کد", "نام"],
    ["F1", "کود"],
  ]);
});

test("buildCsv: escape و round-trip", () => {
  const input = [
    ["نام", "توضیح"],
    ['کود "اوره"', "خط۱\nخط۲"],
  ];
  const text = buildCsv(input);
  assert.ok(text.includes('"کود ""اوره"""'));
  assert.deepEqual(parseCsv(text), input);
});

test("headerMap + cellAt: نام فارسی و alias انگلیسی", () => {
  const map = headerMap(["نام", "code"], { code: "کد" });
  assert.equal(cellAt(["علی", "P1"], map, "نام"), "علی");
  assert.equal(cellAt(["علی", "P1"], map, "کد", "code"), "P1");
  assert.equal(cellAt(["علی", "P1"], map, "غیر موجود"), "");
});

test("isEmptyRow", () => {
  assert.equal(isEmptyRow(["", "  ", ""]), true);
  assert.equal(isEmptyRow(["", "x"]), false);
});
