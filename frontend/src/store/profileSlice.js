import { createSlice, createAsyncThunk } from "@reduxjs/toolkit";
import api from "../api/axios";
import { setUser } from "./authSlice";

const errorOf = (err) => err.response?.data ?? { message: "Network error, please try again" };

export const fetchProfile = createAsyncThunk("profile/fetch", async (_, { rejectWithValue }) => {
  try {
    const res = await api.get("/profile");
    return res.data;
  } catch (err) {
    return rejectWithValue(errorOf(err));
  }
});

// formData: name, phone, bio, avatar (file), remove_avatar
export const updateProfile = createAsyncThunk("profile/update", async (formData, { dispatch, rejectWithValue }) => {
  try {
    const res = await api.post("/profile", formData); // axios sets multipart automatically for FormData
    dispatch(setUser(res.data.user)); // update the navbar name/photo right away
    return res.data;
  } catch (err) {
    return rejectWithValue(errorOf(err));
  }
});

export const changePassword = createAsyncThunk("profile/password", async (data, { rejectWithValue }) => {
  try {
    const res = await api.put("/profile/password", data);
    return res.data;
  } catch (err) {
    return rejectWithValue(errorOf(err));
  }
});

export const fetchMyPayments = createAsyncThunk("profile/payments", async (_, { rejectWithValue }) => {
  try {
    const res = await api.get("/profile/payments");
    return res.data;
  } catch (err) {
    return rejectWithValue(errorOf(err));
  }
});




// ----- certificates (step 7) -----

export const fetchMyCertificates = createAsyncThunk("profile/certificates", async (_, { rejectWithValue }) => {
  try {
    const res = await api.get("/my-certificates");
    return res.data;
  } catch (err) {
    return rejectWithValue(errorOf(err));
  }
});

export const verifyCertificate = createAsyncThunk("profile/verifyCertificate", async (code, { rejectWithValue }) => {
  try {
    const res = await api.get(`/certificates/verify/${encodeURIComponent(code)}`);
    return res.data;
  } catch (err) {
    return rejectWithValue(errorOf(err));
  }
});




const profileSlice = createSlice({
  name: "profile",
  initialState: {
    stats: null,
    loading: false,
    error: null,
    // edit form
    saving: false,
    saveError: null,
    saveMessage: null,
    // password form
    passwordSaving: false,
    passwordError: null,
    passwordMessage: null,
    // payments tab
    payments: [],
    paymentsLoading: false,
    

        // certificates (step 7)
    certificates: [],
    inProgress: [],
    certificatesLoading: false,
    certificatesError: null,
    // verify page
    verified: null,
    verifyLoading: false,
    verifyError: null,
  },
  reducers: {
    clearProfileMessages: (state) => {
      state.saveError = null;
      state.saveMessage = null;
      state.passwordError = null;
      state.passwordMessage = null;
    },
  },
  extraReducers: (builder) => {
    builder
      .addCase(fetchProfile.pending, (state) => {
        state.loading = true;
        state.error = null;
      })
      .addCase(fetchProfile.fulfilled, (state, action) => {
        state.loading = false;
        state.stats = action.payload.stats;
      })
      .addCase(fetchProfile.rejected, (state, action) => {
        state.loading = false;
        state.error = action.payload;
      })

      .addCase(updateProfile.pending, (state) => {
        state.saving = true;
        state.saveError = null;
        state.saveMessage = null;
      })
      .addCase(updateProfile.fulfilled, (state, action) => {
        state.saving = false;
        state.saveMessage = action.payload.message;
      })
      .addCase(updateProfile.rejected, (state, action) => {
        state.saving = false;
        state.saveError = action.payload;
      })

      .addCase(changePassword.pending, (state) => {
        state.passwordSaving = true;
        state.passwordError = null;
        state.passwordMessage = null;
      })
      .addCase(changePassword.fulfilled, (state, action) => {
        state.passwordSaving = false;
        state.passwordMessage = action.payload.message;
      })
      .addCase(changePassword.rejected, (state, action) => {
        state.passwordSaving = false;
        state.passwordError = action.payload;
      })

      .addCase(fetchMyPayments.pending, (state) => { state.paymentsLoading = true; })
      .addCase(fetchMyPayments.fulfilled, (state, action) => {
        state.paymentsLoading = false;
        state.payments = action.payload;
      })
      .addCase(fetchMyPayments.rejected, (state) => { state.paymentsLoading = false; })

            // ----- certificates -----
      .addCase(fetchMyCertificates.pending, (state) => {
        state.certificatesLoading = true;
        state.certificatesError = null;
      })
      .addCase(fetchMyCertificates.fulfilled, (state, action) => {
        state.certificatesLoading = false;
        state.certificates = action.payload.certificates;
        state.inProgress = action.payload.in_progress;
      })
      .addCase(fetchMyCertificates.rejected, (state, action) => {
        state.certificatesLoading = false;
        state.certificatesError = action.payload;
      })

      // ----- verify -----
      .addCase(verifyCertificate.pending, (state) => {
        state.verifyLoading = true;
        state.verifyError = null;
        state.verified = null;
      })
      .addCase(verifyCertificate.fulfilled, (state, action) => {
        state.verifyLoading = false;
        state.verified = action.payload;
      })
      .addCase(verifyCertificate.rejected, (state, action) => {
        state.verifyLoading = false;
        state.verifyError = action.payload;
      });
  },
});

export const { clearProfileMessages } = profileSlice.actions;
export default profileSlice.reducer;