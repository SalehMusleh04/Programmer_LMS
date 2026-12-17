import { configureStore } from "@reduxjs/toolkit";
import authReducer from "./authSlice";
import coursesReducer from "./coursesSlice";
import paymentReducer from "./paymentSlice";
import reviewsReducer from "./reviewsSlice";
import enrollmentReducer from "./enrollmentSlice";
import progressReducer from "./progressSlice";
import quizReducer from "./quizSlice";
import reviewsReducer from "./reviewsSlice";


export const store = configureStore({
  reducer: {
    auth: authReducer,
    courses: coursesReducer,
    payment: paymentReducer,
    reviews: reviewsReducer,
    enrollment: enrollmentReducer,
    progress: progressReducer,
    quiz: quizReducer,

  },
});