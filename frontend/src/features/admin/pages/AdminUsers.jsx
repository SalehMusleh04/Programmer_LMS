import { useCallback, useEffect, useState } from "react";
import api from "../../../api/axios";
import "../styles/users.css";

export default function AdminUsers() {
  const [filters, setFilters] = useState({ search: "", role: "", status: "" });
  const [page, setPage] = useState(1);
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(false);
  const [busy, setBusy] = useState(null);
  const [error, setError] = useState("");
  const [message, setMessage] = useState("");
  const load = useCallback(async (signal) => {
    setLoading(true); setError("");
    try { const result = await api.get("/admin/users", { params: { ...filters, page }, signal }); setData(result.data); }
    catch (err) { if (err.code !== "ERR_CANCELED") setError(err.response?.data?.message || "Could not load users."); }
    finally { if (!signal?.aborted) setLoading(false); }
  }, [filters, page]);
  useEffect(() => { const controller = new AbortController(); load(controller.signal); return () => controller.abort(); }, [load]);
  const change = (event) => { setPage(1); setFilters({ ...filters, [event.target.name]: event.target.value }); };
  const toggle = async (user) => {
    const action = user.status === "banned" ? "unban" : "ban";
    if (!window.confirm(`${action === "ban" ? "Ban" : "Unban"} ${user.name}?`)) return;
    setBusy(user.id); setError(""); setMessage("");
    try { await api.patch(`/admin/users/${user.id}/${action}`); setMessage("User status updated."); await load(); }
    catch (err) { setError(err.response?.data?.message || "Could not update this user."); }
    finally { setBusy(null); }
  };
  return <section className="admin-users"><h1>Users</h1><p>View accounts and manage access.</p><div className="admin-users-filters"><label>Search<input name="search" value={filters.search} onChange={change} placeholder="Name, email or phone" /></label><label>Role<select name="role" value={filters.role} onChange={change}><option value="">All roles</option><option value="student">Student</option><option value="instructor">Instructor</option><option value="admin">Admin</option></select></label><label>Status<select name="status" value={filters.status} onChange={change}><option value="">All statuses</option><option value="active">Active</option><option value="pending">Pending</option><option value="banned">Banned</option></select></label></div>
    {error && <p role="alert">{error}</p>}{message && <p role="status">{message}</p>}{loading && <p>Loading users...</p>}
    {!loading && data && <><div className="admin-users-list">{data.data.length ? data.data.map((user) => <article className="admin-user" key={user.id}><div><strong>{user.name}</strong><p>{user.email}</p><small>{user.role} · {user.status}</small></div>{user.role !== "admin" && <button disabled={busy !== null} onClick={() => toggle(user)}>{busy === user.id ? "Saving..." : user.status === "banned" ? "Unban" : "Ban"}</button>}</article>) : <p>No users found.</p>}</div><div className="admin-users-pagination"><button disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</button><span>Page {data.meta.current_page} of {data.meta.last_page}</span><button disabled={page >= data.meta.last_page} onClick={() => setPage(page + 1)}>Next</button></div></>}
  </section>;
}
