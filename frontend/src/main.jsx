import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import { Provider } from "react-redux";
import { BrowserRouter } from "react-router-dom";
import { store } from "./store/store";
import "./index.css";
import App from "./App.jsx";
import SplashScreen from "./components/SplashScreen.jsx";

createRoot(document.getElementById("root")).render(
  <StrictMode>
    <Provider store={store}>
      <BrowserRouter>
        <SplashScreen><App /></SplashScreen>
      </BrowserRouter>
    </Provider>
  </StrictMode>
);
