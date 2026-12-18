import { editor, languages } from "monaco-editor/editor/editor.api.js";
import EditorWorker from "monaco-editor/editor/editor.worker.js?worker";
import "monaco-editor/languages/definitions/python/register.js";
import "monaco-editor/languages/definitions/javascript/register.js";
import "monaco-editor/languages/definitions/typescript/register.js";
import "monaco-editor/languages/definitions/php/register.js";
import "monaco-editor/languages/definitions/java/register.js";
import "monaco-editor/languages/definitions/cpp/register.js";
import "monaco-editor/languages/definitions/csharp/register.js";
import "monaco-editor/languages/definitions/sql/register.js";
import "monaco-editor/languages/definitions/go/register.js";
import "monaco-editor/languages/definitions/ruby/register.js";

self.MonacoEnvironment = { getWorker: () => new EditorWorker() };

export function createEditor(element, language, value, change) {
  const key = language?.trim().toLowerCase().split(/\s/)[0];
  const aliases = { "c++": "cpp", "c#": "csharp", c: "cpp", js: "javascript", ts: "typescript", python3: "python" };
  const id = aliases[key] || key;
  const instance = editor.create(element, {
    value, language: languages.getLanguages().some(item => item.id === id) ? id : "plaintext",
    ariaLabel: "Your code", theme: "vs-dark", automaticLayout: true,
    tabFocusMode: true, fontSize: 14, lineNumbersMinChars: 3, tabSize: 4,
    scrollBeyondLastLine: false, minimap: { enabled: false }, wordWrap: "on",
    padding: { top: 14, bottom: 14 }, contextmenu: false, links: false,
    scrollbar: { alwaysConsumeMouseWheel: false },
  });
  instance.onDidChangeModelContent(() => change(instance.getValue()));
  return instance;
}
