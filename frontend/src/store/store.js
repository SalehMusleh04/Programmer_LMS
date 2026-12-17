import { configureStore } from "@reduxjs/toolkit";
import authReducer from "./authSlice";
import coursesReducer from "./coursesSlice";
import paymentReducer from "./paymentSlice";
import reviewsReducer from "./reviewsSlice";



export const store = configureStore({
  reducer: {
    auth: authReducer,
    courses: coursesReducer,
    payment: paymentReducer,
    reviews: reviewsReducer,
  },
});