import { createAsyncThunk, createSlice } from "@reduxjs/toolkit";
import api from "../api/axios";

export const fetchQuiz = createAsyncThunk(
  "quiz/fetch",
  async ({ courseId, quizId }, { rejectWithValue }) => {
    try {
      const response = await api.post(`/courses/${courseId}/quizzes/${quizId}/attempts`);
      return response.data;
    } catch (error) {
      return rejectWithValue(
        error.response?.data?.message || "Could not load quiz.",
      );
    }
  },
);

export const submitQuiz = createAsyncThunk(
  "quiz/submit",
  async ({ courseId, quizId, attemptId, answers }, { rejectWithValue }) => {
    try {
      const path = attemptId
        ? `/courses/${courseId}/quizzes/${quizId}/attempts/${attemptId}/submit`
        : `/courses/${courseId}/quizzes/${quizId}`;
      const response = await api.post(path, { answers });
      return response.data;
    } catch (error) {
      return rejectWithValue(
        error.response?.data?.message || "Could not submit quiz.",
      );
    }
  },
);

const quizSlice = createSlice({
  name: "quiz",
  initialState: {
    data: null,
    result: null,
    loading: false,
    error: null,
  },
  reducers: {},
  extraReducers: (builder) => {
    builder
      .addCase(fetchQuiz.pending, (state) => {
        state.loading = true;
        state.data = null;
        state.result = null;
        state.error = null;
      })
      .addCase(fetchQuiz.fulfilled, (state, action) => {
        state.loading = false;
        state.data = action.payload;
      })
      .addCase(fetchQuiz.rejected, (state, action) => {
        state.loading = false;
        state.error = action.payload || action.error.message;
      })
      .addCase(submitQuiz.pending, (state) => {
        state.loading = true;
        state.error = null;
      })
      .addCase(submitQuiz.fulfilled, (state, action) => {
        state.loading = false;
        state.result = action.payload;
        if (action.payload.attempt) state.data.attempts.unshift(action.payload.attempt);
      })
      .addCase(submitQuiz.rejected, (state, action) => {
        state.loading = false;
        state.error = action.payload || action.error.message;
      });
  },
});

export default quizSlice.reducer;
