import { configureStore } from "@reduxjs/toolkit";
import authReducer from "./authSlice";
import coursesReducer from "./coursesSlice";
import enrollmentReducer from "./enrollmentSlice";
import paymentReducer from "./paymentSlice";
import progressReducer from "./progressSlice";
import quizReducer from "./quizSlice";

export const store = configureStore({
  reducer: {
    auth: authReducer,
    courses: coursesReducer,
    enrollment: enrollmentReducer,
    payment: paymentReducer,
    progress: progressReducer,
    quiz: quizReducer,
  },
});