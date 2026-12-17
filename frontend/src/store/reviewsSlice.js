import { createSlice, createAsyncThunk } from "@reduxjs/toolkit";
import api from "../api/axios";

const errorOf = (err) => err.response?.data ?? { message: "Network error, please try again" };

// type = "courses" | "instructors"
export const fetchReviews = createAsyncThunk("reviews/fetch", async ({ type, id, page = 1 }, { rejectWithValue }) => {
  try {
    const res = await api.get(`/${type}/${id}/reviews`, { params: { page } });
    return { ...res.data, page };
  } catch (err) {
    return rejectWithValue(errorOf(err));
  }
});

export const saveReview = createAsyncThunk("reviews/save", async ({ type, id, rating, comment }, { dispatch, rejectWithValue }) => {
  try {
    const res = await api.post(`/${type}/${id}/reviews`, { rating, comment });
    dispatch(fetchReviews({ type, id })); // reload to update the average + list
    return res.data;
  } catch (err) {
    return rejectWithValue(errorOf(err));
  }
});

export const deleteReview = createAsyncThunk("reviews/delete", async ({ type, id, reviewId }, { dispatch, rejectWithValue }) => {
  try {
    await api.delete(`/reviews/${reviewId}`);
    dispatch(fetchReviews({ type, id }));
    return reviewId;
  } catch (err) {
    return rejectWithValue(errorOf(err));
  }
});

const emptySummary = { average: 0, count: 0, distribution: { 5: 0, 4: 0, 3: 0, 2: 0, 1: 0 } };

const reviewsSlice = createSlice({
  name: "reviews",
  initialState: {
    summary: emptySummary,
    list: [],
    meta: { current_page: 1, last_page: 1 },
    myReview: null,
    canReview: false,
    loading: false,
    error: null,
    saving: false,
    saveError: null,
  },
  reducers: {
    clearSaveError: (state) => { state.saveError = null; },
  },
  extraReducers: (builder) => {
    builder
      .addCase(fetchReviews.pending, (state) => {
        state.loading = true;
        state.error = null;
      })
      .addCase(fetchReviews.fulfilled, (state, action) => {
        const { summary, reviews, my_review, can_review, page } = action.payload;
        state.loading = false;
        state.summary = summary;
        // page 1 replaces the list, "Load more" adds to it
        state.list = page === 1 ? reviews.data : [...state.list, ...reviews.data];
        state.meta = { current_page: reviews.current_page, last_page: reviews.last_page };
        state.myReview = my_review;
        state.canReview = can_review;
      })
      .addCase(fetchReviews.rejected, (state, action) => {
        state.loading = false;
        state.error = action.payload;
      })

      .addCase(saveReview.pending, (state) => {
        state.saving = true;
        state.saveError = null;
      })
      .addCase(saveReview.fulfilled, (state, action) => {
        state.saving = false;
        state.myReview = action.payload;
      })
      .addCase(saveReview.rejected, (state, action) => {
        state.saving = false;
        state.saveError = action.payload;
      })

      .addCase(deleteReview.fulfilled, (state) => {
        state.myReview = null;
      });
  },
});

export const { clearSaveError } = reviewsSlice.actions;
export default reviewsSlice.reducer;