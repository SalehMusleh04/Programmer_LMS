import { createSlice, createAsyncThunk } from "@reduxjs/toolkit";
import api from "../api/axios";

export const register = createAsyncThunk("auth/register", async (data, { rejectWithValue }) => {
  try {
    const res = await api.post("/register", data);
    return res.data;
  } catch (err) {
    return rejectWithValue(err.response?.data ?? { message: "Network error, please try again" });
  }
});

export const login = createAsyncThunk("auth/login", async (data, { rejectWithValue }) => {
  try {
    const res = await api.post("/login", data);
    return res.data;
  } catch (err) {
    return rejectWithValue(err.response?.data ?? { message: "Network error, please try again" });
  }
});

export const adminLogin = createAsyncThunk("auth/adminLogin", async (data, { rejectWithValue }) => {
  try {
    const res = await api.post("/admin/login", data);
    return res.data;
  } catch (err) {
    return rejectWithValue(err.response?.data ?? { message: "Network error, please try again" });
  }
});

export const fetchMe = createAsyncThunk("auth/me", async (_, { rejectWithValue }) => {
  try {
    const res = await api.get("/me");
    return res.data;
  } catch (err) {
    return rejectWithValue({ message: err.response?.data?.message || "Unable to check your session. Please try again.", status: err.response?.status ?? null });
  }
}, { condition: (_, { getState }) => getState().auth.sessionStatus !== "loading" });

export const logout = createAsyncThunk("auth/logout", async () => {
  await api.post("/logout");
});

const authSlice = createSlice({
  name: "auth",
  initialState: {
    user: null,
    token: localStorage.getItem("token"),
    loading: false,
    error: null,
    sessionStatus: "idle",
    sessionError: null,
    sessionRequestId: null,
  },
  reducers: {
    clearError: (state) => { state.error = null; },
    setUser: (state, action) => { state.user = action.payload; },
  },
  extraReducers: (builder) => {
    const onAuthSuccess = (state, action) => {
      state.loading = false;
      state.user = action.payload.user;
      state.token = action.payload.token;
      state.sessionStatus = "ready";
      state.sessionError = null;
      state.sessionRequestId = null;
      localStorage.setItem("token", action.payload.token);
    };
    const onPending = (state) => { state.loading = true; state.error = null; };
    const onRejected = (state, action) => { state.loading = false; state.error = action.payload; };
    const clearAuth = (state) => {
      state.loading = false;
      state.user = null;
      state.token = null;
      state.sessionStatus = "idle";
      state.sessionError = null;
      state.sessionRequestId = null;
      localStorage.removeItem("token");
    };

    builder
      .addCase(register.pending, onPending)
      .addCase(register.fulfilled, onAuthSuccess)
      .addCase(register.rejected, onRejected)
      .addCase(login.pending, onPending)
      .addCase(login.fulfilled, onAuthSuccess)
      .addCase(login.rejected, onRejected)
      .addCase(fetchMe.pending, (state, action) => { state.sessionStatus = "loading"; state.sessionError = null; state.sessionRequestId = action.meta.requestId; })
      .addCase(adminLogin.pending, onPending)
      .addCase(adminLogin.fulfilled, onAuthSuccess)
      .addCase(adminLogin.rejected, onRejected)
      .addCase(fetchMe.fulfilled, (state, action) => {
        if (state.sessionRequestId !== action.meta.requestId) return;
        state.loading = false;
        state.user = action.payload;
        state.sessionStatus = "ready";
        state.sessionError = null;
        state.sessionRequestId = null;
      })
      .addCase(fetchMe.rejected, (state, action) => {
        if (state.sessionRequestId !== action.meta.requestId) return;
        if (action.payload?.status === 401) { clearAuth(state); return; }
        state.sessionStatus = "error";
        state.sessionError = action.payload?.message || "Unable to check your session. Please try again.";
        state.sessionRequestId = null;
      })
      .addCase(logout.fulfilled, clearAuth)
      .addCase(logout.rejected, clearAuth);
  },
});

export const { clearError, setUser } = authSlice.actions;
export default authSlice.reducer;
