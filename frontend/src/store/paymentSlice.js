import { createSlice, createAsyncThunk } from "@reduxjs/toolkit";
import api from "../api/axios";

const errorOf = (err) => err.response?.data ?? { message: "Network error, please try again" };

// returns { url } for a paid course, or { enrolled: true } for a free one
export const startCheckout = createAsyncThunk("payment/startCheckout", async (courseId, { rejectWithValue }) => {
  try {
    const res = await api.post(`/courses/${courseId}/checkout`);
    return res.data;
  } catch (err) {
    return rejectWithValue({ ...errorOf(err), status: err.response?.status });
  }
});

// the success page asks the backend if the webhook already marked the payment as paid
export const fetchPaymentStatus = createAsyncThunk("payment/fetchStatus", async (sessionId, { rejectWithValue }) => {
  try {
    const res = await api.get(`/payments/${sessionId}`);
    return res.data;
  } catch (err) {
    return rejectWithValue(errorOf(err));
  }
});

const paymentSlice = createSlice({
  name: "payment",
  initialState: {
    checkoutLoading: false,
    checkoutError: null,
    current: null, // the payment shown on the success page
    statusLoading: false,
    statusError: null,
  },
  reducers: {
    clearCheckoutError: (state) => { state.checkoutError = null; },
    // clear the old payment when we open the success page again
    resetPaymentStatus: (state) => {
      state.current = null;
      state.statusError = null;
    },
  },
  extraReducers: (builder) => {
    builder
      .addCase(startCheckout.pending, (state) => {
        state.checkoutLoading = true;
        state.checkoutError = null;
      })
      .addCase(startCheckout.fulfilled, (state, action) => {
        // paid course: keep the button disabled while the browser goes to Stripe
        state.checkoutLoading = Boolean(action.payload.url);
      })
      .addCase(startCheckout.rejected, (state, action) => {
        state.checkoutLoading = false;
        state.checkoutError = action.payload;
      })

      .addCase(fetchPaymentStatus.pending, (state) => {
        state.statusLoading = true;
        state.statusError = null;
      })
      .addCase(fetchPaymentStatus.fulfilled, (state, action) => {
        state.statusLoading = false;
        state.current = action.payload;
      })
      .addCase(fetchPaymentStatus.rejected, (state, action) => {
        state.statusLoading = false;
        state.statusError = action.payload;
      });
  },
});

export const { clearCheckoutError, resetPaymentStatus } = paymentSlice.actions;
export default paymentSlice.reducer;