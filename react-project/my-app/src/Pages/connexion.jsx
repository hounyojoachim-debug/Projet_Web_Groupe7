import React from 'react';
import "./connexion.scss";
import InputField from "../components/inputField";

function Connexion() {
  return (
    <div className="connexion-page">
      <h2>Connexion </h2>
        <div className="login-container">
        <h2 className="form-title">Login in with</h2>
         <div className="social-login">
            <button type="button" className="social-button">
                <img src="/google.svg" alt="" className="social-logo" />
                Google
                </button>
              <button type="button" className="social-button">
                <img src="/apple.svg" alt="" className="social-logo" /> 
                Apple
                </button>
        </div>
    
        <p className="separator"><span>or</span></p>

        <form action="#" className="login-form">
           <InputField type="email" placeholder="Email adress" icon=""/>
           <InputField type="password" placeholder="Password" icon=""/>
            
            <a href="#" className="forgot-password">Forgot password?</a>
            <button className="login-button">Log In</button>
        </form>

        <p className="signup-link">Don't have an account? <a href="#">Sign up
            </a></p>
    </div>
    </div>
  );
}

export default Connexion;

/*const App = () => {
  return (
)
}*/