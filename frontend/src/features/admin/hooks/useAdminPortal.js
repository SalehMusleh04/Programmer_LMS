import { useSyncExternalStore } from "react";

// The provider root is stable for the lifetime of an Admin page.
// React checks the snapshot again after commit, including direct deep links.
const subscribe = () => () => {};
const getRoot = () => document.querySelector(".admin-root");

export default function useAdminPortal() {
    return useSyncExternalStore(subscribe, getRoot, () => null);
}
