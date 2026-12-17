import { createAsyncThunk, createSlice } from "@reduxjs/toolkit";
import api from "../api/axios";

export const fetchPlayer = createAsyncThunk(
  "progress/player",
  async (courseId) => {
    const response = await api.get(`/courses/${courseId}/player`);
    return response.data;
  },
);

export const completeLesson = createAsyncThunk(
  "progress/complete",
  async ({ courseId, lessonId }, { rejectWithValue }) => {
    try {
      const response = await api.post(
        `/courses/${courseId}/lessons/${lessonId}/complete`,
      );
      return response.data;
    } catch (error) {
      return rejectWithValue(
        error.response?.data?.message || "Could not update progress.",
      );
    }
  },
);

const progressSlice = createSlice({
  name: "progress",
  initialState: {
    data: null,
    loading: false,
    saving: false,
    error: null,
  },
  reducers: {},
  extraReducers: (builder) => {
    builder
      .addCase(fetchPlayer.pending, (state) => {
        state.loading = true;
        state.data = null;
        state.error = null;
      })
      .addCase(fetchPlayer.fulfilled, (state, action) => {
        state.loading = false;
        state.data = action.payload;
      })
      .addCase(fetchPlayer.rejected, (state, action) => {
        state.loading = false;
        state.error = action.error.message;
      })
      .addCase(completeLesson.pending, (state) => {
        state.saving = true;
        state.error = null;
      })
      .addCase(completeLesson.fulfilled, (state, action) => {
        state.saving = false;
        state.data.progress_percent = action.payload.progress_percent;

        if (!state.data.completed_lessons.includes(action.payload.lesson_id)) {
          state.data.completed_lessons.push(action.payload.lesson_id);
        }
      })
      .addCase(completeLesson.rejected, (state, action) => {
        state.saving = false;
        state.error = action.payload || action.error.message;
      });
  },
});

export default progressSlice.reducer;
