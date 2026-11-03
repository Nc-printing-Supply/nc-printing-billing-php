// Copies vendored browser files into public_html/assets (run via `npm run build`).
import { copyFileSync, mkdirSync, writeFileSync } from "node:fs";
const out = "../public_html/assets";
mkdirSync(`${out}/fonts`, { recursive: true });
mkdirSync(`${out}/js`, { recursive: true });
copyFileSync("node_modules/alpinejs/dist/cdn.min.js", `${out}/js/alpine.min.js`);
const faces = [];
for (const w of [300, 400, 500, 600, 700]) {
  for (const sub of ["thai", "latin"]) {
    const f = `sarabun-${sub}-${w}-normal.woff2`;
    copyFileSync(`node_modules/@fontsource/sarabun/files/${f}`, `${out}/fonts/${f}`);
    const range = sub === "thai" ? "U+02D7,U+0303,U+0331,U+0E01-0E5B,U+200C-200D,U+25CC" : "U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD";
    faces.push(`@font-face{font-family:"Sarabun";font-style:normal;font-display:swap;font-weight:${w};src:url(fonts/${f}) format("woff2");unicode-range:${range}}`);
  }
}
writeFileSync("fonts.css", faces.join("\n") + "\n");
console.log("assets copied");
