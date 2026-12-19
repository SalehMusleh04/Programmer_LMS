import { after, beforeEach, test } from "node:test";
import assert from "node:assert/strict";
import { configureStore } from "@reduxjs/toolkit";
import { createServer } from "vite";

const values = new Map();
globalThis.localStorage = {
  getItem: (key) => values.get(key) ?? null,
  setItem: (key, value) => values.set(key, String(value)),
  removeItem: (key) => values.delete(key),
};

const vite = await createServer({ configFile: false, server: { middlewareMode: true }, appType: "custom" });
const { default: reducer, fetchMe, logout } = await vite.ssrLoadModule("/src/store/authSlice.js");
const { default: api } = await vite.ssrLoadModule("/src/api/axios.js");

after(async () => { await vite.close(); });
beforeEach(() => { values.clear(); values.set("token", "token-a"); });

function makeStore() {
  return configureStore({ reducer: { auth: reducer }, preloadedState: { auth: { user: null, token: "token-a", loading: false, error: null, sessionStatus: "idle", sessionError: null, sessionRequestId: null } } });
}

test("a network failure keeps the token and a retry restores the user", async () => {
  const store = makeStore();
  api.get = async () => { throw new Error("offline"); };
  await store.dispatch(fetchMe());
  assert.equal(store.getState().auth.token, "token-a");
  assert.equal(localStorage.getItem("token"), "token-a");
  assert.equal(store.getState().auth.sessionStatus, "error");
  api.get = async () => ({ data: { id: 1, role: "student" } });
  await store.dispatch(fetchMe());
  assert.equal(store.getState().auth.user.id, 1);
  assert.equal(store.getState().auth.sessionStatus, "ready");
});

test("an unauthorized session clears the token", async () => {
  const store = makeStore();
  api.get = async () => { throw { response: { status: 401, data: { message: "Unauthenticated" } } }; };
  await store.dispatch(fetchMe());
  assert.equal(store.getState().auth.token, null);
  assert.equal(localStorage.getItem("token"), null);
});

test("a pending session response cannot restore a user after logout", async () => {
  const store = makeStore();
  let resolveRequest;
  api.get = () => new Promise((resolve) => { resolveRequest = resolve; });
  api.post = async () => ({ data: {} });
  const request = store.dispatch(fetchMe());
  await store.dispatch(logout());
  resolveRequest({ data: { id: 1, role: "student" } });
  await request;
  assert.equal(store.getState().auth.user, null);
  assert.equal(store.getState().auth.token, null);
});
