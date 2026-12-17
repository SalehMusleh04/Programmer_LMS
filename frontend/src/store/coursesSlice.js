import { createSlice, createAsyncThunk } from "@reduxjs/toolkit";
import api from "../api/axios";

// Home page data: stats + categories + latest courses (one request)
export const fetchHome = createAsyncThunk("courses/fetchHome", async (_, { rejectWithValue }) => {
  try {
    const res = await api.get("/home");
    return res.data;
  } catch (err) {
    return rejectWithValue(err.response?.data ?? { message: "Network error, please try again" });
  }
});

const coursesSlice = createSlice({
  name: "courses",
  initialState: {
    home: { stats: null, categories: [], courses: [] },
    homeLoading: false,
    homeError: null,
  },
  reducers: {},
  extraReducers: (builder) => {
    builder
      .addCase(fetchHome.pending, (state) => {
        state.homeLoading = true;
        state.homeError = null;
      })
      .addCase(fetchHome.fulfilled, (state, action) => {
        state.homeLoading = false;
        state.home = action.payload;
      })
      .addCase(fetchHome.rejected, (state, action) => {
        state.homeLoading = false;
        state.homeError = action.payload;
      });
  },
});

export default coursesSlice.reducer;