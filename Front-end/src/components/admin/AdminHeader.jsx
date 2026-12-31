import { useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import { useDispatch } from "react-redux";
import api from "../../api/axios.js";
import { logoutUser } from "../../store/auth/authSlice.js";

const AdminHeader = ({ setSidebarOpen }) => {
  const navigate = useNavigate();
  const dispatch = useDispatch();
  const [darkMode, setDarkMode] = useState(
    () => localStorage.getItem("admin-theme") === "dark"
  );
  const [notifications, setNotifications] = useState([]);
  const [unreadCount, setUnreadCount] = useState(0);
  const [notificationsOpen, setNotificationsOpen] = useState(false);
  const [notificationError, setNotificationError] = useState("");
  const [loggingOut, setLoggingOut] = useState(false);

  /*
  |--------------------------------------------------------------------------
  | Load saved theme
  |--------------------------------------------------------------------------
  */

  useEffect(() => {
    if (darkMode) {
      document.documentElement.classList.add("dark");
    } else {
      document.documentElement.classList.remove("dark");
    }
  }, [darkMode]);

  useEffect(() => {
    let active = true;

    const fetchNotifications = async () => {
      try {
        const response = await api.get("/admin/notifications");

        if (active) {
          setNotifications(response.data?.data || []);
          setUnreadCount(Number(response.data?.unread_count || 0));
          setNotificationError("");
        }
      } catch (error) {
        console.error("Admin notifications could not be loaded:", error);

        if (active) {
          setNotificationError(
            error.response?.data?.message ||
              "Unable to load notifications."
          );
        }
      }
    };

    fetchNotifications();
    const intervalId = window.setInterval(fetchNotifications, 30000);

    return () => {
      active = false;
      window.clearInterval(intervalId);
    };
  }, []);

  /*
  |--------------------------------------------------------------------------
  | Toggle Theme
  |--------------------------------------------------------------------------
  */

  const toggleDarkMode = () => {
    setDarkMode((current) => {
      const newMode = !current;

      if (newMode) {
        document.documentElement.classList.add("dark");
        localStorage.setItem("admin-theme", "dark");
      } else {
        document.documentElement.classList.remove("dark");
        localStorage.setItem("admin-theme", "light");
      }

      return newMode;
    });
  };

  const openOrderNotification = async (notification) => {
    try {
      if (!notification.read_at) {
        await api.patch(
          `/admin/notifications/${notification.id}/read`
        );
        setNotifications((current) =>
          current.map((item) =>
            item.id === notification.id
              ? { ...item, read_at: new Date().toISOString() }
              : item
          )
        );
        setUnreadCount((count) => Math.max(0, count - 1));
      }

      setNotificationsOpen(false);
      navigate(`/admin/orders/${notification.data.order_id}`);
    } catch (error) {
      console.error("Admin notification could not be marked as read:", error);
      setNotificationError(
        error.response?.data?.message ||
          "Unable to open this notification."
      );
    }
  };

  const handleLogout = async () => {
    setLoggingOut(true);

    try {
      await dispatch(logoutUser()).unwrap();
    } catch (error) {
      console.error("Admin logout request failed:", error);
    } finally {
      localStorage.removeItem("token");
      localStorage.removeItem("user");
      navigate("/admin/login", { replace: true });
    }
  };

  return (
    <header
      className="
        sticky
        top-0
        z-30
        flex
        h-16
        items-center
        justify-between
        border-b
        border-gray-200
        bg-white
        px-4
        dark:border-gray-800
        dark:bg-gray-900
        sm:px-6
      "
    >

      {/* LEFT */}

      <div className="flex items-center gap-3">

        <button
          type="button"
          onClick={() => setSidebarOpen(true)}
          className="
            flex
            h-10
            w-10
            items-center
            justify-center
            rounded-lg
            text-xl
            hover:bg-gray-100
            dark:hover:bg-gray-800
            lg:hidden
          "
        >
          ☰
        </button>

        <div>
          <h1 className="text-lg font-semibold text-gray-900 dark:text-white">
            <span className="sm:hidden">Admin</span>
            <span className="hidden sm:inline">Admin Dashboard</span>
          </h1>

          <p className="hidden text-xs text-gray-500 dark:text-gray-400 sm:block">
            Manage your store
          </p>
        </div>

      </div>


      {/* RIGHT */}

      <div className="flex items-center gap-3">

        {/* DARK MODE */}

        <button
          type="button"
          onClick={toggleDarkMode}
          className="
            flex
            h-10
            w-10
            items-center
            justify-center
            rounded-lg
            border
            border-gray-300
            bg-white
            text-lg
            hover:bg-gray-100
            dark:border-gray-700
            dark:bg-gray-800
            dark:hover:bg-gray-700
          "
        >
          {darkMode ? "☀️" : "🌙"}
        </button>


        {/* NOTIFICATION */}

        <div className="relative">
          <button
            type="button"
            aria-label="Notifications"
            aria-expanded={notificationsOpen}
            onClick={() => setNotificationsOpen((open) => !open)}
            className="
              relative
              flex
              h-10
              w-10
              items-center
              justify-center
              rounded-lg
              hover:bg-gray-100
              dark:hover:bg-gray-800
            "
          >
            🔔
            {unreadCount > 0 && (
              <span className="absolute -right-1 -top-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-semibold text-white">
                {unreadCount > 9 ? "9+" : unreadCount}
              </span>
            )}
          </button>

          {notificationsOpen && (
            <div className="absolute right-0 z-50 mt-2 w-80 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-xl dark:border-gray-700 dark:bg-gray-900">
              <div className="border-b border-gray-200 px-4 py-3 dark:border-gray-700">
                <h2 className="text-sm font-semibold text-gray-900 dark:text-white">
                  Notifications
                </h2>
              </div>

              {notificationError ? (
                <p className="px-4 py-4 text-sm text-red-600">
                  {notificationError}
                </p>
              ) : notifications.length === 0 ? (
                <p className="px-4 py-5 text-sm text-gray-500 dark:text-gray-400">
                  No order notifications yet.
                </p>
              ) : (
                <div className="max-h-96 overflow-y-auto">
                  {notifications.map((notification) => (
                    <button
                      key={notification.id}
                      type="button"
                      onClick={() => openOrderNotification(notification)}
                      className={`block w-full border-b border-gray-100 px-4 py-3 text-left last:border-0 hover:bg-gray-50 dark:border-gray-800 dark:hover:bg-gray-800 ${
                        notification.read_at
                          ? ""
                          : "bg-blue-50 dark:bg-blue-950/30"
                      }`}
                    >
                      <span className="block text-sm font-medium text-gray-900 dark:text-white">
                        {notification.data?.title || "New order"}
                      </span>
                      <span className="mt-1 block text-xs text-gray-600 dark:text-gray-300">
                        {notification.data?.message}
                      </span>
                      <span className="mt-1 block text-xs text-gray-400">
                        {notification.created_at
                          ? new Date(notification.created_at).toLocaleString()
                          : ""}
                      </span>
                    </button>
                  ))}
                </div>
              )}
            </div>
          )}
        </div>


        {/* ADMIN */}

        <div className="flex items-center gap-3">

          <div
            className="
              flex
              h-9
              w-9
              items-center
              justify-center
              rounded-full
              bg-black
              text-sm
              font-semibold
              text-white
              dark:bg-white
              dark:text-black
            "
          >
            A
          </div>

          <div className="hidden sm:block">

            <p className="text-sm font-medium text-gray-900 dark:text-white">
              Admin
            </p>

            <p className="text-xs text-gray-500 dark:text-gray-400">
              Administrator
            </p>

          </div>

        </div>

        <button
          type="button"
          onClick={handleLogout}
          disabled={loggingOut}
          aria-label="Log out"
          className="
            flex
            h-10
            w-10
            items-center
            justify-center
            gap-2
            rounded-lg
            border
            border-gray-300
            text-sm
            font-medium
            text-gray-700
            hover:bg-gray-100
            disabled:cursor-wait
            disabled:opacity-60
            dark:border-gray-700
            dark:text-gray-200
            dark:hover:bg-gray-800
            sm:w-auto
            sm:px-3
          "
        >
          <span aria-hidden="true">↪</span>
          <span className="hidden sm:inline">
            {loggingOut ? "Logging out..." : "Logout"}
          </span>
        </button>

      </div>

    </header>
  );
};

export default AdminHeader;