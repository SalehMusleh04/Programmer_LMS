import { createSlice, createAsyncThunk } from "@reduxjs/toolkit";
import api from "../api/axios";

const errorOf = (err) => err.response?.data ?? { message: "Network error, please try again" };

// Home page data: stats + categories + latest courses (one request)
export const fetchHome = createAsyncThunk("courses/fetchHome", async (_, { rejectWithValue }) => {
  try {
    const res = await api.get("/home");
    return res.data;
  } catch (err) {
    return rejectWithValue(errorOf(err));
  }
});

// Course list: params = { search, category, level, price, rating, sort, page }
// signal: lets us cancel an old request when the user changes a filter quickly
export const fetchCourses = createAsyncThunk("courses/fetchCourses", async (params, { signal, rejectWithValue }) => {
  try {
    const res = await api.get("/courses", { params, signal });
    return res.data;
  } catch (err) {
    return rejectWithValue(errorOf(err));
  }
});

export const fetchCategories = createAsyncThunk("courses/fetchCategories", async (_, { rejectWithValue }) => {
  try {
    const res = await api.get("/categories");
    return res.data;
  } catch (err) {
    return rejectWithValue(errorOf(err));
  }
});


// ----- add under fetchCategories -----

// public instructor page: info + stats + published courses
export const fetchInstructor = createAsyncThunk("courses/fetchInstructor", async (id, { rejectWithValue }) => {
  try {
    const res = await api.get(`/instructors/${id}`);
    return res.data;
  } catch (err) {
    return rejectWithValue(errorOf(err));
  }
});

const coursesSlice = createSlice({
  name: "courses",
  initialState: {
    // home
    home: { stats: null, categories: [], courses: [] },
    homeLoading: false,
    homeError: null,
    // course list
    list: [],
    meta: { current_page: 1, last_page: 1, total: 0 },
    listLoading: false,
    listError: null,
    // filter sidebar
    categories: [],

    instructorPage: null,
    instructorLoading: false,
    instructorError: null,
  },
  reducers: {},
  extraReducers: (builder) => {
    builder
      // ----- home -----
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
      })

      // ----- course list -----
      .addCase(fetchCourses.pending, (state) => {
        state.listLoading = true;
        state.listError = null;
      })
      .addCase(fetchCourses.fulfilled, (state, action) => {
        const { data, current_page, last_page, total } = action.payload;
        state.listLoading = false;
        state.list = data;
        state.meta = { current_page, last_page, total };
      })
      .addCase(fetchCourses.rejected, (state, action) => {
        if (action.meta.aborted) return; // we cancelled it ourselves, not a real error
        state.listLoading = false;
        state.listError = action.payload;
      })

      // ----- categories -----
      .addCase(fetchCategories.fulfilled, (state, action) => {
        state.categories = action.payload;
      })

            // ----- public instructor page -----
      .addCase(fetchInstructor.pending, (state) => {
        state.instructorLoading = true;
        state.instructorError = null;
        state.instructorPage = null; // don't show the previous instructor while loading
      })
      .addCase(fetchInstructor.fulfilled, (state, action) => {
        state.instructorLoading = false;
        state.instructorPage = action.payload;
      })
      .addCase(fetchInstructor.rejected, (state, action) => {
        state.instructorLoading = false;
        state.instructorError = action.payload;
      });

      


      
  },
});

export default coursesSlice.reducer;