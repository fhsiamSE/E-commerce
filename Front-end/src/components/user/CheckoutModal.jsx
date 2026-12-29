import { useEffect, useState } from "react";
import api from "../../api/axios.js";
import Loader from "../Loader.jsx";

function CheckoutModal({
  isOpen,
  onClose,
  cartItems = [],
  subtotal = 0,
  shipping = 0,
  discount = 0,
  tax = 0,
  total = 0,
  getProductName,
  getProductImage,
  getProductPrice,
  getQuantity,
  getSize,
  onConfirm,
  onRegister,
  isAuthenticated = false,
  placingOrder = false,
  orderSuccess = false,
}) {
  const deliveryTimeSlots = [
    "09:00-12:00",
    "09:00-21:00",
    "14:00-16:00",
    "16:00-18:00",
    "18:00-20:00",
    "19:00-21:00",
  ];

  const [guestChoice, setGuestChoice] = useState(false);
  const [guestEmail, setGuestEmail] = useState("");
  const [guestPhone, setGuestPhone] = useState("");
  const [guestAddress, setGuestAddress] = useState("");
  const [guestVerificationStep, setGuestVerificationStep] = useState(false);
  const [guestVerificationCode, setGuestVerificationCode] = useState("");
  const [guestVerificationMessage, setGuestVerificationMessage] = useState("");
  const [guestVerificationError, setGuestVerificationError] = useState("");
  const [sendingVerificationCode, setSendingVerificationCode] = useState(false);
  const [deliveryDate, setDeliveryDate] = useState("");
  const [deliveryTime, setDeliveryTime] = useState("");

  const getMinimumDeliveryDate = () => {
    const date = new Date();
    date.setDate(date.getDate() + 2);
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, "0");
    const day = String(date.getDate()).padStart(2, "0");

    return `${year}-${month}-${day}`;
  };

  useEffect(() => {
    if (!isOpen) {
      setGuestChoice(false);
      setGuestEmail("");
      setGuestPhone("");
      setGuestAddress("");
      setGuestVerificationStep(false);
      setGuestVerificationCode("");
      setGuestVerificationMessage("");
      setGuestVerificationError("");
      setDeliveryDate("");
      setDeliveryTime("");
    }
  }, [isOpen]);

  if (!isOpen) {
    return null;
  }

  const sendGuestVerificationCode = async () => {
    setSendingVerificationCode(true);
    setGuestVerificationError("");
    setGuestVerificationMessage("");

    try {
      const response = await api.post("/guest-orders/verification/send", {
        guest_email: guestEmail.trim(),
      });

      setGuestVerificationStep(true);
      setGuestVerificationCode("");
      setGuestVerificationMessage(
        response.data?.message || "A verification code has been sent to your email."
      );
    } catch (error) {
      setGuestVerificationError(
        error.response?.data?.message ||
          "Could not send the verification code. Please try again."
      );
    } finally {
      setSendingVerificationCode(false);
    }
  };

  const handleConfirm = async () => {
    if (!deliveryDate || !deliveryTime) {
      alert("Please select your delivery date and time.");
      return;
    }

    const schedule = {
      delivery_date: deliveryDate,
      delivery_time: deliveryTime,
    };

    if (!isAuthenticated) {
      if (!guestEmail.trim() || !guestPhone.trim() || !guestAddress.trim()) {
        alert("Please enter your email, phone number, and delivery address before confirming the order.");
        return;
      }

      if (!guestVerificationStep) {
        await sendGuestVerificationCode();
        return;
      }

      if (guestVerificationCode.length !== 6) {
        setGuestVerificationError("Enter the 6-digit code sent to your email.");
        return;
      }

      onConfirm({
        guest_email: guestEmail.trim(),
        guest_phone: guestPhone.trim(),
        delivery_address: guestAddress.trim(),
        verification_code: guestVerificationCode,
        ...schedule,
      });
      return;
    }

    onConfirm(schedule);
  };

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 px-4">
      <div className="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-[2rem] bg-white p-6 shadow-2xl">

        {!orderSuccess ? (
          <>
            <div className="flex items-start justify-between">
              <div>
                <p className="text-sm uppercase tracking-[0.3em] text-stone-500">
                  Checkout
                </p>

                <h2 className="mt-2 text-2xl font-semibold text-stone-900">
                  Confirm your order
                </h2>

                <p className="mt-2 text-sm text-stone-500">
                  {!isAuthenticated
                    ? "Verify your email before placing a guest order."
                    : "Please review your order before placing it."}
                </p>
              </div>

              <button
                onClick={onClose}
                disabled={placingOrder}
                className="rounded-full bg-stone-100 px-3 py-2 text-sm text-stone-600 hover:bg-stone-200 disabled:opacity-50"
                type="button"
              >
                ✕
              </button>
            </div>

            {!isAuthenticated && !guestChoice && (
              <div className="mt-6 rounded-2xl border border-amber-200 bg-amber-50 p-5">
                <h3 className="text-base font-semibold text-stone-900">
                  Want to register or buy as a guest?
                </h3>
                <p className="mt-2 text-sm text-stone-600">
                  If you buy as a guest, you will not be able to track your order later.
                </p>

                <div className="mt-5 grid gap-3 sm:grid-cols-2">
                  <button
                    type="button"
                    onClick={onRegister}
                    className="rounded-full border border-black bg-white px-5 py-3 text-sm font-semibold text-black transition hover:bg-stone-100"
                  >
                    Register
                  </button>

                  <button
                    type="button"
                    onClick={() => setGuestChoice(true)}
                    className="rounded-full bg-black px-5 py-3 text-sm font-semibold text-white transition hover:bg-stone-900"
                  >
                    Buy as guest
                  </button>
                </div>
              </div>
            )}

            {!isAuthenticated && guestChoice && (
              <div className="mt-6 space-y-4 rounded-2xl border border-stone-200 bg-stone-50 p-5">
                <div>
                  <label className="mb-2 block text-sm font-medium text-stone-700">
                    Email address
                  </label>
                  <input
                    type="email"
                    value={guestEmail}
                    onChange={(event) => {
                      const nextEmail = event.target.value;
                      if (
                        guestVerificationStep &&
                        nextEmail.trim().toLowerCase() !== guestEmail.trim().toLowerCase()
                      ) {
                        setGuestVerificationStep(false);
                        setGuestVerificationCode("");
                        setGuestVerificationMessage("");
                        setGuestVerificationError("");
                      }
                      setGuestEmail(nextEmail);
                    }}
                    disabled={sendingVerificationCode || placingOrder}
                    placeholder="you@example.com"
                    className="w-full rounded-xl border border-stone-200 bg-white px-3 py-3 text-sm outline-none focus:border-black"
                  />
                </div>

                {guestVerificationStep && (
                  <div className="space-y-3 rounded-xl border border-emerald-200 bg-emerald-50 p-4">
                    <p className="text-sm text-emerald-800">
                      {guestVerificationMessage}
                    </p>
                    <div>
                      <label
                        htmlFor="guest-order-verification-code"
                        className="mb-2 block text-sm font-medium text-stone-700"
                      >
                        Email verification code
                      </label>
                      <input
                        id="guest-order-verification-code"
                        type="text"
                        inputMode="numeric"
                        autoComplete="one-time-code"
                        pattern="[0-9]{6}"
                        maxLength={6}
                        value={guestVerificationCode}
                        onChange={(event) => {
                          setGuestVerificationCode(
                            event.target.value.replace(/\D/g, "").slice(0, 6)
                          );
                          setGuestVerificationError("");
                        }}
                        disabled={placingOrder}
                        placeholder="6-digit code"
                        className="w-full rounded-xl border border-stone-200 bg-white px-3 py-3 text-center text-lg tracking-[0.4em] outline-none focus:border-black"
                      />
                    </div>
                    <button
                      type="button"
                      onClick={sendGuestVerificationCode}
                      disabled={sendingVerificationCode || placingOrder}
                      className="text-sm font-medium text-emerald-800 underline disabled:opacity-50"
                    >
                      {sendingVerificationCode ? "Sending..." : "Resend code"}
                    </button>
                  </div>
                )}

                {guestVerificationError && (
                  <p role="alert" className="text-sm text-red-600">
                    {guestVerificationError}
                  </p>
                )}

                <div>
                  <label className="mb-2 block text-sm font-medium text-stone-700">
                    Phone number
                  </label>
                  <input
                    type="tel"
                    value={guestPhone}
                    onChange={(event) => setGuestPhone(event.target.value)}
                    placeholder="Enter phone number"
                    className="w-full rounded-xl border border-stone-200 bg-white px-3 py-3 text-sm outline-none focus:border-black"
                  />
                </div>

                <div>
                  <label className="mb-2 block text-sm font-medium text-stone-700">
                    Delivery address
                  </label>
                  <textarea
                    value={guestAddress}
                    onChange={(event) => setGuestAddress(event.target.value)}
                    placeholder="Enter delivery address"
                    rows={3}
                    className="w-full resize-none rounded-xl border border-stone-200 bg-white px-3 py-3 text-sm outline-none focus:border-black"
                  />
                </div>

                <button
                  type="button"
                  onClick={() => setGuestChoice(false)}
                  className="text-sm font-medium text-stone-600 underline"
                >
                  Back to options
                </button>
              </div>
            )}

            {(isAuthenticated || guestChoice) && (
              <div className="mt-6 rounded-2xl border border-stone-200 bg-stone-50 p-5">
                <h3 className="mb-4 text-sm font-semibold text-stone-900">
                  Choose delivery date and time
                </h3>

                <div className="grid gap-4 sm:grid-cols-2">
                  <div>
                    <label className="mb-2 block text-sm font-medium text-stone-700">
                      Delivery date
                    </label>
                    <input
                      type="date"
                      value={deliveryDate}
                      min={getMinimumDeliveryDate()}
                      onChange={(event) => setDeliveryDate(event.target.value)}
                      required
                      className="w-full rounded-xl border border-stone-200 bg-white px-3 py-3 text-sm outline-none focus:border-black"
                    />
                    <p className="mt-1 text-xs text-stone-500">
                      Earliest delivery is 2 days from today.
                    </p>
                  </div>

                  <div>
                    <label className="mb-2 block text-sm font-medium text-stone-700">
                      Delivery time
                    </label>
                    <select
                      value={deliveryTime}
                      onChange={(event) => setDeliveryTime(event.target.value)}
                      required
                      className="w-full rounded-xl border border-stone-200 bg-white px-3 py-3 text-sm outline-none focus:border-black"
                    >
                      <option value="">Select a time slot</option>
                      {deliveryTimeSlots.map((slot) => (
                        <option key={slot} value={slot}>
                          {slot}
                        </option>
                      ))}
                    </select>
                    <p className="mt-1 text-xs text-stone-500">
                      Select one of the available delivery time slots.
                    </p>
                  </div>
                </div>
              </div>
            )}

            <div className="mt-6 rounded-2xl border border-stone-200">
              <div className="bg-stone-100 px-5 py-3 text-sm font-semibold uppercase tracking-[0.2em] text-stone-600">
                Your order
              </div>

              <div className="divide-y divide-stone-200">
                {cartItems.map((item) => {
                  const price = getProductPrice(item);
                  const quantity = getQuantity(item);
                  const size = getSize(item);

                  return (
                    <div
                      key={item.id}
                      className="flex items-center justify-between gap-4 p-4"
                    >
                      <div className="flex items-center gap-3">
                        <img
                          src={getProductImage(item)}
                          alt={getProductName(item)}
                          className="h-16 w-16 rounded-2xl"
                        />

                        <div>
                          <p className="text-sm font-semibold text-stone-900">
                            {getProductName(item)}
                          </p>

                          {size && (
                            <p className="mt-1 text-xs text-stone-500">
                              {`Size: ${size}`}
                            </p>
                          )}

                          <p className="mt-1 text-xs text-stone-500">
                            Qty: {quantity}
                          </p>
                        </div>
                      </div>

                      <p className="text-sm font-semibold text-stone-900">
                        ¥{(price * quantity).toFixed(2)}
                      </p>
                    </div>
                  );
                })}
              </div>
            </div>

            <div className="mt-6 rounded-2xl bg-stone-50 p-5">
              <div className="space-y-3">
                <div className="flex justify-between text-sm text-stone-600">
                  <span>Subtotal</span>
                  <span>¥{subtotal.toFixed(2)}</span>
                </div>

                <div className="flex justify-between text-sm text-stone-600">
                  <span>Shipping</span>
                  <span>¥{shipping.toFixed(2)}</span>
                </div>

                <div className="flex justify-between text-sm text-stone-600">
                  <span>Discount</span>
                  <span className="text-emerald-700">
                    -¥{discount.toFixed(2)}
                  </span>
                </div>

                <div className="flex justify-between text-sm text-stone-600">
                  <span>Tax (8%)</span>
                  <span>¥{tax.toFixed(2)}</span>
                </div>

                <div className="flex justify-between border-t border-stone-200 pt-3 text-lg font-semibold text-stone-900">
                  <span>Total</span>
                  <span>¥{total.toFixed(2)}</span>
                </div>
              </div>
            </div>

            <div className="mt-6 flex gap-3">
              <button
                onClick={onClose}
                disabled={placingOrder || sendingVerificationCode}
                className="w-full rounded-full border border-stone-300 px-5 py-3 text-sm font-semibold text-stone-700 transition hover:border-black hover:text-black disabled:opacity-50"
                type="button"
              >
                Back to cart
              </button>

              <button
                onClick={handleConfirm}
                disabled={
                  placingOrder ||
                  sendingVerificationCode ||
                  !deliveryDate ||
                  !deliveryTime ||
                  (!isAuthenticated && (
                    !guestChoice ||
                    !guestEmail.trim() ||
                    !guestPhone.trim() ||
                    !guestAddress.trim() ||
                    (guestVerificationStep && guestVerificationCode.length !== 6)
                  ))
                }
                className="w-full rounded-full bg-black px-5 py-3 text-sm font-semibold text-white transition hover:bg-stone-900 disabled:cursor-not-allowed disabled:opacity-60"
                type="button"
              >
                {placingOrder || sendingVerificationCode
                  ? <Loader inline size={22} label={sendingVerificationCode ? "Sending code..." : "Placing order..."} />
                  : isAuthenticated
                    ? "Confirm order"
                    : guestChoice
                      ? guestVerificationStep
                        ? "Verify & place order"
                        : "Send verification code"
                      : "Continue"}
              </button>
            </div>
          </>
        ) : (
          <div className="py-12 text-center">
            <div className="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-emerald-100 text-3xl">
              ✓
            </div>

            <h2 className="mt-5 text-2xl font-semibold text-stone-900">
              Order placed successfully!
            </h2>

            <p className="mt-2 text-sm text-stone-500">
              Thank you for your order.
            </p>
            <p className="mt-4 text-sm font-medium text-stone-700">
              Delivery: {deliveryDate} at {deliveryTime}
            </p>
          </div>
        )}
      </div>
    </div>
  );
}

export default CheckoutModal;