import { useState } from "react";
import { Link, Route, Routes, useNavigate } from "react-router-dom";
import Header from "./components/Header";
import Footer from "./components/Footer";
import AuthModal, { type AuthMode } from "./components/AuthModal";
import HomePage from "./pages/HomePage";
import ProductPage from "./pages/ProductPage";

export default function App() {
  const navigate = useNavigate();
  const [authMode, setAuthMode] = useState<AuthMode | null>(null);

  // Searching always goes to the homepage, with the text in the URL
  const handleSearch = (q: string) => navigate(q ? `/?q=${encodeURIComponent(q)}` : "/");

  return (
    <>
      <Header onSearch={handleSearch} onOpenAuth={setAuthMode} />

      <Routes>
        <Route path="/" element={<HomePage />} />
        <Route path="/product/:id" element={<ProductPage />} />
        <Route
          path="*"
          element={
            <main className="wrap section">
              <h2>Page not found</h2>
              <Link className="back" to="/">Back to products</Link>
            </main>
          }
        />
      </Routes>

      <Footer />

      {authMode && (
        <AuthModal
          mode={authMode}
          onModeChange={setAuthMode}
          onClose={() => setAuthMode(null)}
        />
      )}
    </>
  );
}