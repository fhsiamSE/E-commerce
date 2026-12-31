import React, {
  useEffect,
  useRef,
  useState,
} from "react";

import { useDispatch, useSelector } from "react-redux";
import { useNavigate } from "react-router-dom";

import {
  getWishlist,
  addToWishlist,
  removeFromWishlist,
} from "../../store/wishlistSlice.js";
import { addToCart as addToCartAction } from "../../store/cartSlice.js";
import { getImageUrl } from "../../utils/imageUrl.js";


function Product({
  products = [],
  productType = "Products",
  slider = false,
  limit = 10,
}) {
  const navigate = useNavigate();
  const dispatch = useDispatch();

  const sliderRef = useRef(null);

  /*
  |--------------------------------------------------------------------------
  | Wishlist Redux
  |--------------------------------------------------------------------------
  */

  const {
    wishlistIds = [],
    actionLoading = false,
    error: wishlistError,
    success: wishlistSuccess,
  } = useSelector(
    (state) => state.wishlist
  );

  const isAuthenticated = useSelector(
    (state) => state.auth.isAuthenticated
  );


  /*
  |--------------------------------------------------------------------------
  | Local Message
  |--------------------------------------------------------------------------
  */

  const [message, setMessage] = useState(null);
  const [quickAddProduct, setQuickAddProduct] = useState(null);
  const [quickAddSize, setQuickAddSize] = useState("");
  const [addingProductId, setAddingProductId] = useState(null);

  const getAvailableVariants = (product) =>
    (product?.variants || []).filter(
      (variant) => Number(variant.stock || 0) > 0
    );

  const addVariantToCart = async (product, variant) => {
    if (!product?.id || !variant?.id) {
      setMessage({ type: "error", text: "This product has no available size." });
      return;
    }

    const stock = Number(variant.stock || 0);
    if (stock < 1) {
      setMessage({ type: "error", text: "This size is out of stock." });
      return;
    }

    setAddingProductId(product.id);
    try {
      if (isAuthenticated) {
        await dispatch(addToCartAction({
          product_id: product.id,
          variant_id: variant.id,
          quantity: 1,
        })).unwrap();
      } else {
        const cartKey = "guest_cart";
        const storedCart = JSON.parse(localStorage.getItem(cartKey) || "[]");
        const cartItemId = `${product.id}-${variant.id}`;
        const existingIndex = storedCart.findIndex((item) => item.id === cartItemId);

        if (existingIndex >= 0) {
          const nextQuantity = Number(storedCart[existingIndex].quantity || 0) + 1;
          if (nextQuantity > stock) {
            throw new Error(`Only ${stock} item(s) are available.`);
          }
          storedCart[existingIndex] = { ...storedCart[existingIndex], quantity: nextQuantity };
        } else {
          storedCart.push({
            id: cartItemId,
            product_id: product.id,
            variant_id: variant.id,
            quantity: 1,
            product: {
              ...product,
              name: product.product_name || product.name,
              product_name: product.product_name || product.name,
              images: product.images || [],
            },
            variant,
          });
        }

        localStorage.setItem(cartKey, JSON.stringify(storedCart));
        window.dispatchEvent(new Event("guest-cart-updated"));
      }

      setMessage({ type: "success", text: "Product added to cart." });
      setQuickAddProduct(null);
      setQuickAddSize("");
    } catch (error) {
      setMessage({
        type: "error",
        text: typeof error === "string" ? error : error?.message || "Unable to add product to cart.",
      });
    } finally {
      setAddingProductId(null);
      window.setTimeout(() => setMessage(null), 3000);
    }
  };

  const handleQuickAdd = (event, product) => {
    event.stopPropagation();
    const availableVariants = getAvailableVariants(product);
    const availableSizes = [...new Set(availableVariants.map((variant) => variant.size).filter(Boolean))];

    if (availableVariants.length === 0) {
      setMessage({ type: "error", text: "This product is out of stock." });
      window.setTimeout(() => setMessage(null), 3000);
      return;
    }

    if (availableSizes.length > 1) {
      setQuickAddProduct(product);
      setQuickAddSize("");
      return;
    }

    addVariantToCart(product, availableVariants[0]);
  };

  const handleConfirmQuickAdd = (event) => {
    event.stopPropagation();
    const variant = getAvailableVariants(quickAddProduct).find(
      (item) => item.size === quickAddSize
    );
    addVariantToCart(quickAddProduct, variant);
  };


  /*
  |--------------------------------------------------------------------------
  | Load Wishlist
  |--------------------------------------------------------------------------
  */

  useEffect(() => {
    if (isAuthenticated) {
      dispatch(getWishlist());
    }
  }, [dispatch, isAuthenticated]);


  /*
  |--------------------------------------------------------------------------
  | Wishlist Success Message
  |--------------------------------------------------------------------------
  */

  useEffect(() => {
    if (!wishlistSuccess) return;

    setMessage({
      type: "success",
      text: wishlistSuccess,
    });

    const timer = setTimeout(() => {
      setMessage(null);
    }, 2500);

    return () => clearTimeout(timer);
  }, [wishlistSuccess]);


  /*
  |--------------------------------------------------------------------------
  | Wishlist Error Message
  |--------------------------------------------------------------------------
  */

  useEffect(() => {
    if (!wishlistError) return;

    setMessage({
      type: "error",
      text: wishlistError,
    });

    const timer = setTimeout(() => {
      setMessage(null);
    }, 3000);

    return () => clearTimeout(timer);
  }, [wishlistError]);


  /*
  |--------------------------------------------------------------------------
  | Display Products
  |--------------------------------------------------------------------------
  */

  const displayedProducts = slider
    ? products.slice(0, limit)
    : products;


  /*
  |--------------------------------------------------------------------------
  | Check Wishlist
  |--------------------------------------------------------------------------
  */

  const isWishlisted = (productId) => {
    return wishlistIds.some(
      (id) => Number(id) === Number(productId)
    );
  };


  /*
  |--------------------------------------------------------------------------
  | Wishlist Toggle
  |--------------------------------------------------------------------------
  */

  const handleWishlist = async (
    event,
    product
  ) => {
    event.stopPropagation();

    if (!product?.id) {
      setMessage({
        type: "error",
        text: "Product ID is missing.",
      });

      return;
    }

    if (!isAuthenticated) {
      navigate("/login");
      return;
    }

    try {
      if (isWishlisted(product.id)) {
        await dispatch(
          removeFromWishlist(product.id)
        ).unwrap();
      } else {
        await dispatch(
          addToWishlist(product.id)
        ).unwrap();
      }
    } catch (error) {
      console.error(
        "Wishlist action error:",
        error
      );

      setMessage({
        type: "error",
        text:
          typeof error === "string"
            ? error
            : "Wishlist action failed.",
      });

      setTimeout(() => {
        setMessage(null);
      }, 3000);
    }
  };


  /*
  |--------------------------------------------------------------------------
  | Slider
  |--------------------------------------------------------------------------
  */

  const scrollNext = () => {
    if (!sliderRef.current) return;

    sliderRef.current.scrollBy({
      left: sliderRef.current.clientWidth,
      behavior: "smooth",
    });
  };


  const scrollPrevious = () => {
    if (!sliderRef.current) return;

    sliderRef.current.scrollBy({
      left: -sliderRef.current.clientWidth,
      behavior: "smooth",
    });
  };


  /*
  |--------------------------------------------------------------------------
  | Product Card
  |--------------------------------------------------------------------------
  */

  const ProductCard = ({
    product,
  }) => {
    const wishlisted = isWishlisted(
      product.id
    );

    const image = getImageUrl(
      product.images?.[0]?.image ||
        product.images?.[0]?.image_url
    );


    return (
      <div
        role="link"
        tabIndex={0}
        aria-label={`View details for ${product.product_name || product.name || "product"}`}
        onClick={() => navigate(`/products/${product.id}`)}
        onKeyDown={(event) => {
          if (
            event.target === event.currentTarget &&
            (event.key === "Enter" || event.key === " ")
          ) {
            event.preventDefault();
            navigate(`/products/${product.id}`);
          }
        }}
        className="
          flex
          h-full
          flex-col
          justify-between
          rounded-2xl
          border
          border-gray-200
          bg-white
          p-3
          shadow-sm
          transition
          hover:shadow-lg
          cursor-pointer
          focus:outline-none
          focus-visible:ring-2
          focus-visible:ring-black
          sm:p-4
        "
      >

        {/* ======================================================
            IMAGE
        ======================================================= */}

        <div>

          <div
            className="
              relative
              aspect-square
              w-full
              overflow-hidden
              rounded-xl
              bg-gray-100
            "
          >

            <img
              src={image}
              alt={
                product.product_name ||
                product.name ||
                "Product"
              }
              className="
                h-full
                w-full
                object-contain
                transition-transform
                duration-300
                hover:scale-105
              "
            />


            {/* ==================================================
                PRODUCT TAG
            =================================================== */}

            {product.tag && (
              <span
                className="
                  absolute
                  left-2
                  top-2
                  rounded-full
                  bg-black
                  px-2
                  py-0.5
                  text-[9px]
                  font-semibold
                  uppercase
                  tracking-wide
                  text-white
                  sm:left-3
                  sm:top-3
                  sm:px-2.5
                  sm:py-1
                  sm:text-[10px]
                "
              >
                {product.tag}
              </span>
            )}


            {/* ==================================================
                WISHLIST
            =================================================== */}

            <button
              type="button"
              disabled={actionLoading}
              onClick={(event) => {
                event.stopPropagation();
                handleWishlist(
                  event,
                  product
                );
              }}
              aria-label={
                wishlisted
                  ? "Remove from wishlist"
                  : "Add to wishlist"
              }
              className={`
                absolute
                right-2
                top-2
                rounded-full
                bg-white/90
                p-1.5
                text-xs
                shadow-sm
                transition
                sm:right-3
                sm:top-3
                sm:p-2
                sm:text-sm

                ${
                  wishlisted
                    ? "text-pink-500 hover:bg-pink-100"
                    : "text-gray-400 hover:bg-gray-100 hover:text-gray-500"
                }

                disabled:cursor-not-allowed
                disabled:opacity-70
              `}
            >
              <span
                className={
                  wishlisted
                    ? "text-pink-500"
                    : "text-gray-400"
                }
              >
                ♥
              </span>
            </button>

          </div>


          {/* ==================================================
              PRODUCT INFORMATION
          =================================================== */}

          <div className="mt-3 sm:mt-4">

            <h3
              className="
                line-clamp-1
                text-xs
                font-semibold
                text-gray-900
                sm:text-sm
              "
            >
              {product.product_name ||
                product.name ||
                "Product"}
            </h3>


            <p
              className="
                mt-1
                line-clamp-2
                text-[10px]
                leading-4
                text-gray-600
                sm:text-xs
              "
            >
              {product.description ||
                "No description available."}
            </p>


            {/* Price */}

            <div
              className="
                mt-2
                flex
                items-center
                justify-between
                gap-2
                sm:mt-3
              "
            >

              <p
                className="
                  text-sm
                  font-bold
                  text-gray-900
                  sm:text-base
                "
              >
                ¥
                {Number(
                  product.price || 0
                ).toFixed(2)}
              </p>


              {product.originalPrice && (
                <p
                  className="
                    text-[10px]
                    text-gray-400
                    line-through
                    sm:text-xs
                  "
                >
                  ¥
                  {Number(
                    product.originalPrice
                  ).toFixed(2)}
                </p>
              )}

            </div>

          </div>

        </div>


        {/* ======================================================
            SHOW DETAILS
        ======================================================= */}

        <div className="mt-3 sm:mt-4">

          <div className="grid grid-cols-2 gap-2">
            <button
              type="button"
              onClick={(event) => handleQuickAdd(event, product)}
              disabled={addingProductId === product.id}
              className="w-full rounded-full border border-black bg-white px-2 py-1.5 text-[10px] font-semibold text-black transition hover:bg-gray-100 disabled:opacity-60 sm:px-3 sm:py-2 sm:text-xs"
            >
              {addingProductId === product.id ? "Adding..." : "Add to Cart"}
            </button>

            <button
              type="button"
              onClick={(event) => {
                event.stopPropagation();
                navigate(`/products/${product.id}`);
              }}
              className="w-full rounded-full bg-black px-2 py-1.5 text-[10px] font-semibold text-white transition hover:bg-gray-800 sm:px-3 sm:py-2 sm:text-xs"
            >
              Details
            </button>
          </div>

        </div>

      </div>
    );
  };


  /*
  |--------------------------------------------------------------------------
  | Render
  |--------------------------------------------------------------------------
  */

  return (
    <section
      className="
        relative
        mx-auto
        w-full
        max-w-7xl
        px-3
        py-6
        sm:px-4
        sm:py-8
      "
    >

      {/* =========================================================
          SUCCESS / ERROR MESSAGE
      ========================================================== */}

      {message && (
        <div
          className={`
            fixed
            right-4
            top-20
            z-50
            rounded-xl
            px-5
            py-3
            text-sm
            font-medium
            text-white
            shadow-lg

            ${
              message.type === "success"
                ? "bg-green-600"
                : "bg-red-600"
            }
          `}
        >
          {message.text}
        </div>
      )}

      {quickAddProduct && (
        <div
          className="fixed inset-0 z-[60] flex items-center justify-center bg-black/50 px-4"
          onClick={() => setQuickAddProduct(null)}
          role="presentation"
        >
          <div
            role="dialog"
            aria-modal="true"
            aria-labelledby="quick-add-title"
            className="w-full max-w-sm rounded-2xl bg-white p-5 shadow-xl"
            onClick={(event) => event.stopPropagation()}
          >
            <h2 id="quick-add-title" className="text-lg font-semibold text-gray-900">
              Select a size
            </h2>
            <p className="mt-1 text-sm text-gray-500">
              {quickAddProduct.product_name || quickAddProduct.name}
            </p>
            <div className="mt-4 grid grid-cols-3 gap-2">
              {[...new Set(getAvailableVariants(quickAddProduct).map((variant) => variant.size).filter(Boolean))].map((size) => (
                <button
                  key={size}
                  type="button"
                  aria-pressed={quickAddSize === size}
                  onClick={() => setQuickAddSize(size)}
                  className={`rounded-lg border px-3 py-2 text-sm font-medium ${quickAddSize === size ? "border-black bg-black text-white" : "border-gray-300 text-gray-700 hover:border-black"}`}
                >
                  {size}
                </button>
              ))}
            </div>
            <div className="mt-5 flex gap-3">
              <button
                type="button"
                onClick={() => setQuickAddProduct(null)}
                className="w-full rounded-full border border-gray-300 px-4 py-2.5 text-sm font-semibold text-gray-700"
              >
                Cancel
              </button>
              <button
                type="button"
                onClick={handleConfirmQuickAdd}
                disabled={!quickAddSize || addingProductId === quickAddProduct.id}
                className="w-full rounded-full bg-black px-4 py-2.5 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50"
              >
                {addingProductId === quickAddProduct.id ? "Adding..." : "Add to Cart"}
              </button>
            </div>
          </div>
        </div>
      )}


      {/* =========================================================
          HEADER
      ========================================================== */}

      <div
        className="
          mb-4
          flex
          items-center
          justify-between
          gap-2
          sm:mb-5
        "
      >

        <h1
          className="
            text-lg
            font-bold
            text-gray-900
            sm:text-xl
            lg:text-2xl
          "
        >
          {productType}
        </h1>


        <div className="flex items-center gap-1.5 sm:gap-2">

          {slider && (
            <button
              type="button"
              onClick={() => navigate("/products")}
              className="rounded-full bg-black px-2.5 py-1.5 text-[10px] font-semibold text-white transition hover:bg-gray-800 sm:px-3 sm:text-xs lg:hidden"
            >
              See all products
            </button>
          )}

          {/* Slider Buttons */}

          {slider &&
            displayedProducts.length > 5 && (
              <div
                className="
                  hidden
                  items-center
                  gap-1.5
                  lg:flex
                "
              >

                <button
                  type="button"
                  onClick={scrollPrevious}
                  className="
                    flex
                    h-8
                    w-8
                    items-center
                    justify-center
                    rounded-full
                    border
                    border-gray-300
                    text-sm
                    text-gray-700
                    transition
                    hover:border-black
                    hover:bg-black
                    hover:text-white
                  "
                >
                  ←
                </button>


                <button
                  type="button"
                  onClick={scrollNext}
                  className="
                    flex
                    h-8
                    w-8
                    items-center
                    justify-center
                    rounded-full
                    border
                    border-gray-300
                    text-sm
                    text-gray-700
                    transition
                    hover:border-black
                    hover:bg-black
                    hover:text-white
                  "
                >
                  →
                </button>

              </div>
            )}


        </div>

      </div>


      {/* =========================================================
          SLIDER
      ========================================================== */}

      {slider ? (
        <>

          {/* Mobile + Tablet */}

          <div
            className="
              grid
              grid-cols-2
              gap-3
              sm:grid-cols-3
              sm:gap-4
              lg:hidden
            "
          >
            {displayedProducts.map(
              (product) => (
                <ProductCard
                  key={product.id}
                  product={product}
                />
              )
            )}
          </div>


          {/* Desktop */}

          <div
            ref={sliderRef}
            className="
              hidden
              gap-4
              overflow-hidden
              lg:flex
            "
          >
            {displayedProducts.map(
              (product) => (
                <div
                  key={product.id}
                  className="
                    min-w-[calc(20%-13px)]
                    flex-1
                  "
                >
                  <ProductCard
                    product={product}
                  />
                </div>
              )
            )}
          </div>

        </>
      ) : (

        /* =======================================================
           NORMAL PRODUCT GRID
        ======================================================== */

        <div
          className="
            grid
            grid-cols-2
            gap-3
            sm:grid-cols-3
            sm:gap-4
            lg:grid-cols-5
          "
        >
          {products.map(
            (product) => (
              <ProductCard
                key={product.id}
                product={product}
              />
            )
          )}
        </div>

      )}

    </section>
  );
}

export default Product;