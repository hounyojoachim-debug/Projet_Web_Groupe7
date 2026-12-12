/*import "./App.scss";
import Navbar from "./components/Navbar/Navbar";
import NotificationWatcher from "./components/NotificationWatcher";
import Acceuil from "./components/Acceuil/Acceuil";
function App() {
  return( 
  <div className="app"> 
    <section className="conteneur-accueil">
    <div className="accueil">
      <Navbar/>
      <Accueil/>
    </div>
  </section>
  </div> 
  );
}

export default App;
*/ 
import "./App.scss";
import { BrowserRouter, Navigate, Routes, Route, Outlet, useLocation } from "react-router-dom";
import { useEffect } from "react";
import Navbar from "./components/Navbar/Navbar";
import NotificationWatcher from "./components/NotificationWatcher";
import Accueil from "./components/Accueil/acceuil";
import Connexion from "./Pages/connexion";
import Presence from "./Pages/presence";
import Programme from "./Pages/programme";
import Consultation from "./Pages/consultation";
import Demandes from "./Pages/demandes";
import Notifications from "./Pages/notifications";
import Administration from "./Pages/administration";
import Profil from "./Pages/profil";

function MainLayout() {
  return (
    <div className="app">
      <section className="conteneur-accueil">
        <div className="accueil">
          <Navbar />
          <NotificationWatcher />
          <Outlet />
        </div>
      </section>
    </div>
  );
}

function DocumentTitle() {
  const { pathname } = useLocation();
  useEffect(() => {
    const titles = {
      "/accueil": "Accueil", "/connexion": "Connexion", "/reset-password": "Réinitialiser le mot de passe",
      "/presence": "Présences", "/programme": "Emploi du temps", "/consultation": "Rapports de présence",
      "/demandes": "Demandes d’absence", "/notifications": "Notifications",
      "/administration": "Administration", "/profil": "Mon compte",
    };
    document.title = `${titles[pathname] || "Accueil"} | School Presence`;
  }, [pathname]);
  return null;
}

function App() {
  return (
    <BrowserRouter>
      <DocumentTitle />
      <Routes>
        <Route path="/connexion" element={<Connexion />} />
        <Route path="/reset-password" element={<Connexion />} />
        <Route path="/" element={<MainLayout />}>
          <Route index element={<Navigate to="/accueil" replace />} />
          <Route path="accueil" element={<Accueil />} />
          <Route path="presence" element={<Presence />} />
          <Route path="programme" element={<Programme />} />
          <Route path="consultation" element={<Consultation />} />
          <Route path="demandes" element={<Demandes />} />
          <Route path="notifications" element={<Notifications />} />
          <Route path="administration" element={<Administration />} />
          <Route path="profil" element={<Profil />} />
          <Route path="*" element={<Navigate to="/accueil" replace />} />
        </Route>
      </Routes>
    </BrowserRouter>
  );
}

export default App;
