import { useState } from "react";
import { Link, useLocation, useSearchParams } from "react-router-dom";
import api from "../../../api/axios.js";
import shopLogo from "../../../assets/images/shopLogo.png";

function VerifyEmail() {
  const [searchParams] = useSearchParams();
  const location = useLocation();
  const [email, setEmail] = useState(searchParams.get("email") || "");
  const [code, setCode] = useState("");
  const [loading, setLoading] = useState(false);
  const [resending, setResending] = useState(false);
  const [error, setError] = useState("");
  const [message, setMessage] = useState(
    location.state?.verificationEmailSent === false
      ? "We could not send the code. Check the email address and request a new code."
      : "We sent a 6-digit verification code to your email. It expires in 10 minutes."
  );
  const [verified, setVerified] = useState(false);

  const handleVerify = async (event) => {
    event.preventDefault();
    setLoading(true);
    setError("");
    setMessage("");

    try {
      const response = await api.post("/email/verification/verify", {
        email: email.trim(),
        code,
      });

      setVerified(true);
      setMessage(response.data?.message || "Email verified. You can now sign in.");
    } catch (requestError) {
      setError(
        requestError.response?.data?.message ||
          "Unable to verify your email. Please try again."
      );
    } finally {
      setLoading(false);
    }
  };

  const handleResend = async () => {
    setResending(true);
    setError("");
    setMessage("");

    try {
      const response = await api.post("/email/verification/resend", {
        email: email.trim(),
      });

      setCode("");
      setMessage(
        response.data?.message ||
          "If this email needs verification, a new code has been sent."
      );
    } catch (requestError) {
      setError(
        requestError.response?.data?.message ||
          "Unable to resend the verification code. Please try again later."
      );
    } finally {
      setResending(false);
    }
  };

  return (
    <div className="flex min-h-screen items-center justify-center bg-[#fff5ef] px-4 py-10">
      <div className="w-full max-w-md rounded-2xl bg-white p-7 shadow-xl sm:p-10">
        <div className="mb-6 flex items-center justify-between gap-4">
          <div>
            <p className="text-sm text-gray-400">Sarima Super Mart</p>
            <h1 className="mt-2 text-2xl font-bold text-black">
              Verify your email
            </h1>
          </div>
          <img
            src={shopLogo}
            alt="Sarima Super Mart"
            className="h-16 w-auto shrink-0 object-contain"
          />
        </div>

        {message && (
          <p
            role="status"
            className="mb-5 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800"
          >
            {message}
          </p>
        )}

        {error && (
          <p
            role="alert"
            className="mb-5 rounded-lg bg-red-100 p-3 text-sm text-red-700"
          >
            {error}
          </p>
        )}

        {!verified && (
          <>
            <form onSubmit={handleVerify} className="space-y-4">
              <div>
                <label htmlFor="verification-email" className="text-sm text-gray-700">
                  Email
                </label>
                <input
                  id="verification-email"
                  type="email"
                  autoComplete="email"
                  required
                  value={email}
                  onChange={(event) => setEmail(event.target.value)}
                  className="mt-2 w-full rounded-md bg-[#fff5f2] px-4 py-3 text-sm text-gray-700 outline-none focus:ring-2 focus:ring-[#ff7357]"
                />
              </div>

              <div>
                <label htmlFor="verification-code" className="text-sm text-gray-700">
                  6-digit verification code
                </label>
                <input
                  id="verification-code"
                  type="text"
                  inputMode="numeric"
                  autoComplete="one-time-code"
                  pattern="[0-9]{6}"
                  maxLength={6}
                  required
                  value={code}
                  onChange={(event) =>
                    setCode(event.target.value.replace(/\D/g, "").slice(0, 6))
                  }
                  className="mt-2 w-full rounded-md bg-[#fff5f2] px-4 py-3 text-center text-xl tracking-[0.4em] text-gray-700 outline-none focus:ring-2 focus:ring-[#ff7357]"
                />
              </div>

              <button
                type="submit"
                disabled={loading || code.length !== 6}
                className="w-full rounded-full bg-[#ff7357] px-6 py-3 text-sm font-semibold text-white transition hover:bg-[#ff6244] disabled:cursor-not-allowed disabled:opacity-50"
              >
                {loading ? "Verifying..." : "Verify email"}
              </button>
            </form>

            <button
              type="button"
              onClick={handleResend}
              disabled={resending || !email.trim()}
              className="mt-4 w-full text-sm font-medium text-[#ff7357] hover:text-[#ff6244] disabled:cursor-not-allowed disabled:opacity-50"
            >
              {resending ? "Sending..." : "Resend verification code"}
            </button>
          </>
        )}

        {verified && (
          <Link
            to="/login"
            className="block rounded-full bg-[#ff7357] px-6 py-3 text-center text-sm font-semibold text-white transition hover:bg-[#ff6244]"
          >
            Continue to sign in
          </Link>
        )}
      </div>
    </div>
  );
}

export default VerifyEmail;
