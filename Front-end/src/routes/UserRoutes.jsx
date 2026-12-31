import {
  Routes,
  Route,
  Navigate,
} from "react-router-dom";

// User pages
import Home from "../pages/users/landingPage/Home";

import AllProducts from "../pages/users/product/AllProducts";
import CategoryProducts from "../pages/users/product/CategoryProducts";
import ProductDetails from "../pages/users/product/ProductDetails";
import HotDeals from "../pages/users/product/HotDeals";
import CountryProducts from "../pages/users/product/CountryProducts";

import ContactUs from "../pages/users/companyInfo/ContactUs";
import FAQ from "../pages/users/companyInfo/FAQ";
import Profile from "../pages/users/user/Profile";
import WishList from "../pages/users/user/WishList";
import Cart from "../pages/users/product/Cart";
import OrderList from "../pages/users/user/OrderList";

import Login from "../pages/users/auth/Login";
import Register from "../pages/users/auth/Register";
import VerifyEmail from "../pages/users/auth/VerifyEmail";




// =========================================================
// PROTECTED USER ROUTE
// =========================================================

function ProtectedRoute({ children }) {
  const isLoggedIn = !!localStorage.getItem("token");

  return isLoggedIn ? (
    children
  ) : (
    <Navigate to="/login" replace />
  );
}


// =========================================================
// USER ROUTES
// =========================================================

function UserRoutes() {
  return (
    <Routes>

      {/* =====================================================
          HOME
      ====================================================== */}

      <Route
        path="/"
        element={<Home />}
      />


      {/* =====================================================
          AUTH
      ====================================================== */}

      <Route
        path="/login"
        element={<Login />}
      />

      <Route
        path="/register"
        element={<Register />}
      />

      <Route
        path="/verify-email"
        element={<VerifyEmail />}
      />


      {/* =====================================================
          PRODUCTS
      ====================================================== */}

      <Route
        path="/products"
        element={<AllProducts />}
      />

      <Route
        path="/HotDeals"
        element={<HotDeals />}
      />

      <Route
        path="/country/:country"
        element={<CountryProducts />}
      />


      <Route
        path="/category/:category"
        element={<CategoryProducts />}
      />


      <Route
        path="/products/:id"
        element={<ProductDetails />}
      />


      {/* =====================================================
          CONTACT
      ====================================================== */}

      <Route
        path="/contact"
        element={<ContactUs />}
      />

      <Route
        path="/faq"
        element={<FAQ />}
      />


      {/* =====================================================
          PROFILE
      ====================================================== */}

      <Route
        path="/profile"
        element={
          <ProtectedRoute>
            <Profile />
          </ProtectedRoute>
        }
      />


      {/* =====================================================
          WISHLIST
      ====================================================== */}

      <Route
        path="/wishlist"
        element={
          <ProtectedRoute>
            <WishList />
          </ProtectedRoute>
        }
      />


      {/* =====================================================
          CART
      ====================================================== */}

      <Route
        path="/cart"
        element={<Cart />}
      />


      {/* =====================================================
          ORDERS
      ====================================================== */}

      <Route
        path="/orders"
        element={
          <ProtectedRoute>
            <OrderList />
          </ProtectedRoute>
        }
      />


      {/* =====================================================
          FALLBACK
      ====================================================== */}

      <Route
        path="*"
        element={
          <Navigate
            to="/"
            replace
          />
        }
      />

    </Routes>
  );
}

export default UserRoutes;